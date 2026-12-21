<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Campaigns\Concerns\ProvidesEbayCampaignAdsBadgeSummary;
use App\Http\Controllers\Controller;
use App\Models\EbayMetric;
use App\Services\EbayChannelMetricsService;
use App\Support\Marketplace\EbayCampaignEndedListingRemap;
use App\Support\Marketplace\EbayListingEnded;
use App\Support\CpMasterDil;
use App\Support\EbayListingReportHistory;
use App\Support\EbayLtoCvr;
use App\Support\EbayYesterdaySpend;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class EbayCampaignAdsController extends Controller
{
    use ProvidesEbayCampaignAdsBadgeSummary;

    protected function includeYSpendBadges(): bool
    {
        return true;
    }

    public function index()
    {
        $dil = DB::table('ebay_sbid_rules')->where('key', 'ebay1_dil')->first();
        $dilData = $dil ? json_decode($dil->rule, true) : $this->defaultDilRule();

        return view('campaign.ebay-campaign-ads', [
            'dilRule' => $dilData,
        ]);
    }

    public function getRule()
    {
        $rule = DB::table('ebay_sbid_rules')->where('key', 'ebay1')->first();
        return response()->json($rule ? json_decode($rule->rule, true) : $this->defaultRule());
    }

    public function saveRule(Request $request)
    {
        $bands       = $request->input('bands', []);
        $threshold   = $request->input('l7_views_threshold', 70);
        $l30SoldMax  = $request->input('l30_sold_es_bid_max', 0);

        if (empty($bands) || !is_array($bands)) {
            return response()->json(['error' => 'Invalid rule data'], 422);
        }
        if (!is_numeric($threshold) || $threshold < 0) {
            return response()->json(['error' => 'l7_views_threshold must be a non-negative number'], 422);
        }
        if (!is_numeric($l30SoldMax) || $l30SoldMax < 0) {
            return response()->json(['error' => 'l30_sold_es_bid_max must be a non-negative number'], 422);
        }

        // Sort bands by scvr_max ascending
        usort($bands, fn($a, $b) => $a['scvr_max'] <=> $b['scvr_max']);

        $rule = [
            'l7_views_threshold'   => (float) $threshold,
            'l30_sold_es_bid_max' => (float) $l30SoldMax,
            'bands'                => $bands,
        ];

        DB::table('ebay_sbid_rules')->updateOrInsert(
            ['key' => 'ebay1'],
            ['rule' => json_encode($rule), 'updated_at' => now()]
        );

        return response()->json(['success' => true, 'rule' => $rule]);
    }

    /**
     * Dilution rule — configurable DIL% color bands.
     * Stored in ebay_sbid_rules under key 'ebay1_dil' (no extra table needed).
     * DIL = (L30 sold / inventory) * 100. Bands evaluated ascending by dil_max,
     * first band where DIL <= dil_max wins.
     */
    public function getDilRule()
    {
        $rule = DB::table('ebay_sbid_rules')->where('key', 'ebay1_dil')->first();
        return response()->json($rule ? json_decode($rule->rule, true) : $this->defaultDilRule());
    }

    public function saveDilRule(Request $request)
    {
        $bands = $request->input('bands', []);

        if (empty($bands) || !is_array($bands)) {
            return response()->json(['error' => 'Invalid rule data'], 422);
        }

        usort($bands, fn($a, $b) => $a['dil_max'] <=> $b['dil_max']);

        $rule = ['bands' => $bands];

        DB::table('ebay_sbid_rules')->updateOrInsert(
            ['key' => 'ebay1_dil'],
            ['rule' => json_encode($rule), 'updated_at' => now()]
        );

        return response()->json(['success' => true, 'rule' => $rule]);
    }

    private function defaultDilRule(): array
    {
        return [
            'bands' => [
                ['dil_max' => 16.66, 'bid' => 9.1, 'label' => 'Red',    'color' => '#a00211'],
                ['dil_max' => 25,    'bid' => 7.1, 'label' => 'Yellow', 'color' => '#ffc107'],
                ['dil_max' => 50,    'bid' => 4.1, 'label' => 'Green',  'color' => '#28a745'],
                ['dil_max' => 9999,  'bid' => 2.1, 'label' => 'Pink',   'color' => '#e83e8c'],
            ]
        ];
    }

    /** Push the Ads Rule PMT bid of the chosen listings (refused while the PMT switch is off). */
    public function pushSelected(Request $request)
    {
        $listingIds = $request->input('listing_ids', []);
        if (empty($listingIds) || ! is_array($listingIds)) {
            return response()->json(['error' => 'No listings selected'], 422);
        }

        $result = app(\App\Services\EbayPmtPushService::class)->applyPmtChanged('ebay1', false, $listingIds);
        if (! empty($result['error'])) {
            return response()->json(['error' => $result['error']], 500);
        }

        return response()->json($result);
    }

    /**
     * Dynamic SBID — bid from SCVR bands.
     * Returns 0.0 when SCVR (CVR) is 0 — no L30 sales means no signal to bid on.
     * Callers MUST treat 0 as "skip / no SBID".
     *
     * $ctx may carry extra metric values (ebay_price, ebay_l30, views) so that a
     * matched band can resolve its bid dynamically from a nested sub-rule.
     */
    private function getBidFromBands(float $scvr, array $bands, array $ctx = []): float
    {
        if ($scvr <= 0) {
            return 0.0;
        }
        $ctx['scvr'] = $scvr;
        foreach ($bands as $band) {
            if ($scvr <= (float)($band['scvr_max'] ?? 9999)) {
                return $this->resolveBandBid($band, $ctx);
            }
        }
        $last = end($bands);
        return $last ? $this->resolveBandBid($last, $ctx) : 2.1;
    }

    /**
     * Resolve a single band's bid. If the band carries a dynamic sub-rule, the bid
     * is chosen from its sub-bands using the configured metric value; otherwise the
     * band's flat bid is used.
     *
     * sub = ['metric' => 'ebay_price'|'scvr'|'ebay_l30'|'views',
     *        'bands'  => [['max' => float, 'bid' => float], ...]]
     */
    private function resolveBandBid(array $band, array $ctx): float
    {
        $sub = $band['sub'] ?? null;
        if (is_array($sub) && !empty($sub['metric']) && !empty($sub['bands']) && is_array($sub['bands'])) {
            $val = (float)($ctx[$sub['metric']] ?? 0);
            foreach ($sub['bands'] as $sb) {
                if ($val <= (float)($sb['max'] ?? 9999)) {
                    return (float)($sb['bid'] ?? $band['bid'] ?? 2.1);
                }
            }
            $lastSub = end($sub['bands']);
            return (float)($lastSub['bid'] ?? $band['bid'] ?? 2.1);
        }
        return (float)($band['bid'] ?? 9.1);
    }

    /**
     * Combined SCVR + DIL bid.
     * If EITHER the SCVR value or the DIL value lands in its Pink (catch-all / last)
     * band, the Pink bid is returned (e.g. 2.1) — even when both are Pink. Otherwise
     * the normal SCVR rule decides (and still returns 0 / skip when SCVR = 0).
     */
    private function resolveCombinedBid(float $scvr, array $sbidBands, float $dil, array $dilBands, array $ctx = []): float
    {
        if ($this->isPinkBand($dil, $dilBands)) {
            return $this->pinkBid($dilBands);
        }
        if ($this->isPinkBand($scvr, $sbidBands)) {
            return $this->pinkBid($sbidBands);
        }
        return $this->getBidFromBands($scvr, $sbidBands, $ctx);
    }

    /** True when $value falls in the last (catch-all / Pink) band. */
    private function isPinkBand(float $value, array $bands): bool
    {
        $n = count($bands);
        if ($n === 0) {
            return false;
        }
        foreach ($bands as $i => $band) {
            $max = (float)($band['scvr_max'] ?? $band['dil_max'] ?? 9999);
            if ($value <= $max) {
                return $i === $n - 1;
            }
        }
        return true;
    }

    /** Bid of the last (Pink / catch-all) band. */
    private function pinkBid(array $bands): float
    {
        $last = end($bands);
        return (float)($last['bid'] ?? 2.1);
    }

    /** Normalize a SKU for matching shopify_skus (unicode spaces → single space, upper). */
    private function normSku(?string $s): string
    {
        $s = (string)$s;
        $s = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xE2\x80\x87", "\xE2\x80\x8B"], ' ', $s);
        return strtoupper(preg_replace('/\s+/u', ' ', trim($s)));
    }

    /** Load DIL bands from rule (fallback to defaults). */
    private function dilBands(): array
    {
        $dil = DB::table('ebay_sbid_rules')->where('key', 'ebay1_dil')->first();
        return $dil ? (json_decode($dil->rule, true)['bands'] ?? $this->defaultDilRule()['bands']) : $this->defaultDilRule()['bands'];
    }

    /** Shopify rows keyed by normalized SKU for DIL (inv / quantity). */
    private function shopifyByNormSku(array $skus): array
    {
        $map = [];
        foreach (\App\Models\ShopifySku::whereIn('sku', $skus)->get() as $s) {
            $k = $this->normSku($s->sku);
            if ($k !== '' && !isset($map[$k])) {
                $map[$k] = $s;
            }
        }
        return $map;
    }

    public function getCampaignList()
    {
        $campaigns = DB::table('ebay_campaign_ads')
            ->where('funding_strategy', 'COST_PER_SALE')
            ->where('campaign_status', 'RUNNING')
            ->whereNotNull('campaign_id')
            ->select('campaign_id', 'campaign_name')
            ->distinct()
            ->orderBy('campaign_name')
            ->get();

        return response()->json($campaigns);
    }

    public function enrollInCampaign(Request $request)
    {
        $listingIds  = $request->input('listing_ids', []);
        $campaignId  = $request->input('campaign_id');

        if (empty($listingIds) || !$campaignId) {
            return response()->json(['error' => 'listing_ids and campaign_id required'], 422);
        }

        // Load rule
        $ruleConfig = $this->sbidRuleConfig();
        $bands        = $ruleConfig['bands'] ?? [];
        $dilBands     = $this->dilBands();

        $ads = DB::table('ebay_campaign_ads')
            ->whereIn('listing_id', $listingIds)
            ->get()
            ->keyBy('listing_id');

        $metrics = EbayMetric::whereIn('item_id', $listingIds)
            ->get()
            ->keyBy('item_id');

        $shopifyMap = $this->shopifyByNormSku(
            $ads->pluck('sku')->merge($metrics->pluck('sku'))->filter()->unique()->values()->all()
        );

        try {
            $service = new \App\Services\EbayApiService();
            $token   = $service->generateBearerToken();
        } catch (\Exception $e) {
            return response()->json(['error' => 'Token error: ' . $e->getMessage()], 500);
        }

        $results = [];
        $success = 0;
        $failed  = 0;

        // Listings whose ad already exists on eBay (create returns "already exists").
        // We retry these as a bid update by listing_id after the loop so bulk enroll
        // still works even when our local table is out of sync with eBay.
        $retryUpdate = [];

        $skipped = 0;
        $pmt = app(\App\Services\EbayPmtPushService::class);
        $pmtBids = $pmt->newAdBids('ebay1', $listingIds); // null = switch off, the S Bid rule applies

        foreach ($listingIds as $requestedId) {
            $lid    = (string) $requestedId;
            $adRow  = $ads->get($lid);
            $metric = $metrics->get($lid);
            $sku    = trim((string) ($adRow?->sku ?? $metric?->sku ?? ''));
            $localStatus = strtoupper(trim((string) ($adRow?->campaign_status ?? '')));

            if (in_array($localStatus, ['RUNNING', 'PAUSED'], true)) {
                $results[] = [
                    'listing_id' => $lid,
                    'sku' => $sku !== '' ? $sku : $metric?->sku,
                    'status' => 'skipped',
                    'reason' => 'Already in a '.$localStatus.' campaign',
                ];
                $skipped++;
                continue;
            }

            $metricEnded = EbayListingEnded::isEnded($metric?->listing_status ?? null);
            $needsLiveId = $localStatus === 'ENDED' || $localStatus === 'INACTIVE' || ! $metric || $metricEnded;
            if ($needsLiveId && $sku !== '') {
                $liveId = EbayCampaignEndedListingRemap::liveItemIdForSku($sku, $lid, $token);
                if ($liveId !== '' && $liveId !== $lid) {
                    $lid = EbayCampaignEndedListingRemap::remapAdsRow('ebay_campaign_ads', (string) $requestedId, $liveId, $sku);
                    $adRow = DB::table('ebay_campaign_ads')->where('listing_id', $lid)->first();
                    $metric = EbayMetric::where('item_id', $lid)->first()
                        ?: EbayListingEnded::preferredRow(EbayMetric::class, $sku);
                    $localStatus = strtoupper(trim((string) ($adRow?->campaign_status ?? '')));
                    if (in_array($localStatus, ['RUNNING', 'PAUSED'], true)) {
                        $results[] = [
                            'listing_id' => $lid,
                            'sku' => $sku,
                            'status' => 'skipped',
                            'reason' => 'SKU already '.$localStatus.' on listing '.$lid,
                        ];
                        $skipped++;
                        continue;
                    }
                }
            }

            $views  = (float)($metric?->views ?? 0);
            $l7     = (float)($metric?->l7_views ?? 0);
            $l30    = (float)($metric?->ebay_l30 ?? 0);
            $scvr   = $views > 0 ? ($l30 / $views) * 100 : 0;

            $shop = $metric ? ($shopifyMap[$this->normSku($metric->sku)] ?? ($sku !== '' ? ($shopifyMap[$this->normSku($sku)] ?? null) : null)) : ($sku !== '' ? ($shopifyMap[$this->normSku($sku)] ?? null) : null);
            $inv  = (float)($shop->inv ?? 0);
            $qty  = (float)($shop->quantity ?? 0);
            $dil  = $inv > 0 ? ($qty / $inv) * 100 : 0;

            $esBid = (float)($adRow?->suggested_bid ?? 0);
            $noBidReason = 'No SBID — ES Bid fallback with no ES Bid, or 0 CVR & DIL not Pink';

            if ($pmtBids !== null) {
                // A relisted SKU can have a new listing id by now, so ask again for that one.
                $decision = $pmtBids[$lid] ?? ($pmt->newAdBids('ebay1', [$lid])[$lid] ?? null);
                $bid = (float) ($decision['bid'] ?? 0);
                $noBidReason = 'Ads Rule PMT: '.($decision['reason'] ?? 'no bid');
            } elseif ($this->shouldUseEsBid($l30, $l7, $ruleConfig)) {
                $bid = $esBid;
            } else {
                $bid = $this->resolveCombinedBid($scvr, $bands, $dil, $dilBands, [
                    'ebay_price' => (float)($metric?->ebay_price ?? 0),
                    'ebay_l30'   => $l30,
                    'views'      => $views,
                ]);
            }

            if ($bid <= 0) {
                $results[] = ['listing_id' => $lid, 'sku' => $metric?->sku, 'status' => 'skipped', 'reason' => $noBidReason];
                $skipped++;
                continue;
            }

            try {
                // Create ad in campaign with listing_id + bid
                $resp = \Illuminate\Support\Facades\Http::withToken($token)
                    ->withHeaders(['Content-Type' => 'application/json'])
                    ->post("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/ad", [
                        'listingId'     => $lid,
                        'bidPercentage' => (string)$bid,
                    ]);

                if ($resp->successful() || $resp->status() === 201) {
                    $adData = $resp->json();
                    // Update our local table
                    DB::table('ebay_campaign_ads')
                        ->where('listing_id', $lid)
                        ->update([
                            'campaign_id'      => $campaignId,
                            'funding_strategy' => 'COST_PER_SALE',
                            'campaign_status'  => 'RUNNING',
                            'bid_percentage'   => $bid,
                            'promote_with_ad'  => 'AD_ALREADY_CREATED',
                            'ad_id'            => $adData['adId'] ?? null,
                            'updated_at'       => now(),
                        ]);

                    $results[] = ['listing_id' => $lid, 'sku' => $metric?->sku, 'status' => 'enrolled', 'bid' => $bid . '%'];
                    $success++;
                } else {
                    $errMsg = $resp->json()['errors'][0]['message'] ?? (string) $resp->status();
                    // "An ad for listing Id ... already exists" — the ad is already in this
                    // campaign (our table just wasn't synced). Retry as a bid update below.
                    if (stripos((string) $errMsg, 'already exists') !== false) {
                        $retryUpdate[] = [
                            'listingId'     => $lid,
                            'bidPercentage' => (string) $bid,
                            'sku'           => $metric?->sku,
                            'bid'           => $bid,
                        ];
                    } elseif ($this->isEndedOrInvalidListing($errMsg)) {
                        $retrySku = trim((string) ($sku !== '' ? $sku : ($metric?->sku ?? '')));
                        $liveId = $retrySku !== ''
                            ? EbayCampaignEndedListingRemap::liveItemIdForSku($retrySku, $lid, $token)
                            : $lid;
                        if ($liveId !== '' && $liveId !== $lid) {
                            $lid = EbayCampaignEndedListingRemap::remapAdsRow('ebay_campaign_ads', (string) $requestedId, $liveId, $retrySku ?: null);
                            $retryResp = \Illuminate\Support\Facades\Http::withToken($token)
                                ->withHeaders(['Content-Type' => 'application/json'])
                                ->post("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/ad", [
                                    'listingId' => $lid,
                                    'bidPercentage' => (string) $bid,
                                ]);
                            if ($retryResp->successful() || $retryResp->status() === 201) {
                                $adData = $retryResp->json();
                                DB::table('ebay_campaign_ads')
                                    ->where('listing_id', $lid)
                                    ->update([
                                        'campaign_id' => $campaignId,
                                        'funding_strategy' => 'COST_PER_SALE',
                                        'campaign_status' => 'RUNNING',
                                        'bid_percentage' => $bid,
                                        'promote_with_ad' => 'AD_ALREADY_CREATED',
                                        'ad_id' => $adData['adId'] ?? null,
                                        'updated_at' => now(),
                                    ]);
                                $results[] = [
                                    'listing_id' => $lid,
                                    'sku' => $retrySku !== '' ? $retrySku : $metric?->sku,
                                    'status' => 'enrolled',
                                    'bid' => $bid.'%',
                                    'reason' => 'Remapped ended listing to '.$lid,
                                ];
                                $success++;
                                continue;
                            }
                            if (stripos((string) ($retryResp->json()['errors'][0]['message'] ?? ''), 'already exists') !== false) {
                                $retryUpdate[] = [
                                    'listingId' => $lid,
                                    'bidPercentage' => (string) $bid,
                                    'sku' => $retrySku !== '' ? $retrySku : $metric?->sku,
                                    'bid' => $bid,
                                ];
                                continue;
                            }
                        }
                        DB::table('ebay_campaign_ads')->where('listing_id', $lid)
                            ->update(['campaign_status' => 'ENDED', 'updated_at' => now()]);
                        $results[] = ['listing_id' => $lid, 'sku' => $metric?->sku, 'status' => 'skipped', 'reason' => $errMsg];
                        $skipped++;
                    } else {
                        $results[] = ['listing_id' => $lid, 'sku' => $metric?->sku, 'status' => 'failed', 'reason' => $errMsg];
                        $failed++;
                    }
                }
            } catch (\Exception $e) {
                $results[] = ['listing_id' => $lid, 'sku' => $metric?->sku, 'status' => 'failed', 'reason' => $e->getMessage()];
                $failed++;
            }
        }

        // Retry the "already exists" listings as a single bulk bid update on the
        // campaign. Ones that update successfully are synced locally and counted as
        // enrolled; ones that still fail (e.g. ad lives in a different campaign) are
        // reported as failed.
        if (!empty($retryUpdate)) {
            $payload = array_map(fn($r) => [
                'listingId'     => $r['listingId'],
                'bidPercentage' => $r['bidPercentage'],
            ], $retryUpdate);

            try {
                $resp = \Illuminate\Support\Facades\Http::withToken($token)
                    ->withHeaders(['Content-Type' => 'application/json'])
                    ->post("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/bulk_update_ads_bid_by_listing_id",
                        ['requests' => $payload]);

                if ($resp->successful()) {
                    // Map per-listing outcomes from the bulk response (when provided).
                    $perListing = [];
                    foreach (($resp->json()['responses'] ?? []) as $r) {
                        $rid = (string) ($r['listingId'] ?? '');
                        if ($rid === '') continue;
                        $code = (int) ($r['statusCode'] ?? 200);
                        $ok   = $code >= 200 && $code < 300 && empty($r['errors']);
                        $perListing[$rid] = $ok ? true : ($r['errors'][0]['message'] ?? 'Bid update failed');
                    }

                    foreach ($retryUpdate as $r) {
                        $rid = (string) $r['listingId'];
                        $outcome = $perListing[$rid] ?? true; // 200 with no detail → assume ok
                        if ($outcome === true) {
                            DB::table('ebay_campaign_ads')
                                ->where('listing_id', $rid)
                                ->update([
                                    'campaign_id'      => $campaignId,
                                    'funding_strategy' => 'COST_PER_SALE',
                                    'campaign_status'  => 'RUNNING',
                                    'bid_percentage'   => $r['bid'],
                                    'promote_with_ad'  => 'AD_ALREADY_CREATED',
                                    'updated_at'       => now(),
                                ]);
                            $results[] = ['listing_id' => $rid, 'sku' => $r['sku'], 'status' => 'enrolled', 'bid' => $r['bid'] . '%'];
                            $success++;
                        } elseif ($this->isEndedOrInvalidListing((string) $outcome)) {
                            DB::table('ebay_campaign_ads')->where('listing_id', $rid)
                                ->update(['campaign_status' => 'ENDED', 'updated_at' => now()]);
                            $results[] = ['listing_id' => $rid, 'sku' => $r['sku'], 'status' => 'skipped', 'reason' => $outcome];
                            $skipped++;
                        } else {
                            $results[] = ['listing_id' => $rid, 'sku' => $r['sku'], 'status' => 'failed', 'reason' => $outcome];
                            $failed++;
                        }
                    }
                } else {
                    $reason = 'Already exists; bid update failed (HTTP ' . $resp->status() . ')';
                    foreach ($retryUpdate as $r) {
                        $results[] = ['listing_id' => $r['listingId'], 'sku' => $r['sku'], 'status' => 'failed', 'reason' => $reason];
                        $failed++;
                    }
                }
            } catch (\Exception $e) {
                foreach ($retryUpdate as $r) {
                    $results[] = ['listing_id' => $r['listingId'], 'sku' => $r['sku'], 'status' => 'failed', 'reason' => $e->getMessage()];
                    $failed++;
                }
            }
        }

        return response()->json([
            'success' => $success,
            'failed'  => $failed,
            'skipped' => $skipped,
            'results' => $results,
        ]);
    }

    /**
     * Eligible (RECOMMENDED) listings with stock and a price, not already RUNNING/PAUSED, are enrolled with the
     * same S Bid the Enroll button uses. eBay 1 campaigns are named "Campaign <date>" (no parent naming like eBay 2),
     * so they go into the newest RUNNING cost-per-sale campaign. A listing whose S Bid works out to 0 is skipped.
     *
     * @return array{success:int,failed:int,skipped:int,created_campaigns:int,results:array<int,array<string,mixed>>,error?:string}
     */
    public function autoEnrollEligible(bool $dryRun = false, ?int $limit = null): array
    {
        $empty = ['success' => 0, 'failed' => 0, 'skipped' => 0, 'created_campaigns' => 0, 'results' => []];

        $listingIds = $this->eligibleListingIdsForAutoEnroll();
        if ($limit !== null && $limit > 0) {
            $listingIds = array_slice($listingIds, 0, $limit);
        }
        if ($listingIds === []) {
            return $empty;
        }

        try {
            $token = (new \App\Services\EbayApiService())->generateBearerToken();
        } catch (\Exception $e) {
            $empty['error'] = 'Token error: '.$e->getMessage();

            return $empty;
        }

        $campaign = $this->newestRunningCpsCampaign($token);
        if (! $campaign) {
            $empty['error'] = 'No RUNNING cost-per-sale campaign to enroll into.';

            return $empty;
        }

        $out = $empty;
        foreach (array_chunk($listingIds, 20) as $batch) {
            if ($dryRun) {
                foreach ($batch as $lid) {
                    $out['results'][] = [
                        'listing_id' => $lid,
                        'sku' => $this->skuForListing((string) $lid),
                        'status' => 'would_enroll',
                        'reason' => $campaign['campaign_name'],
                        'campaign_id' => $campaign['campaign_id'],
                    ];
                    $out['success']++;
                }
                continue;
            }

            $data = $this->enrollInCampaign(new Request([
                'listing_ids' => $batch,
                'campaign_id' => $campaign['campaign_id'],
            ]))->getData(true);

            if (! empty($data['error'])) {
                foreach ($batch as $lid) {
                    $out['results'][] = ['listing_id' => $lid, 'sku' => $this->skuForListing((string) $lid), 'status' => 'failed', 'reason' => $data['error']];
                    $out['failed']++;
                }
                continue;
            }
            foreach ($data['results'] ?? [] as $row) {
                $row['campaign_name'] = $campaign['campaign_name'];
                $out['results'][] = $row;
            }
            $out['success'] += (int) ($data['success'] ?? 0);
            $out['failed'] += (int) ($data['failed'] ?? 0);
            $out['skipped'] += (int) ($data['skipped'] ?? 0);
            usleep(200000);
        }

        return $out;
    }

    public function autoEnrollEligibleHttp()
    {
        $out = $this->autoEnrollEligible();
        if (! empty($out['error'])) {
            return response()->json(['error' => $out['error']], 500);
        }

        return response()->json($out);
    }

    /**
     * Ads Rule PMT only changes bids of ads that already exist. An ACTIVE listing with stock that is in no campaign at
     * all (eBay "promote with ad" = UNDETERMINED / blank, no campaign_id) therefore stays at 0 bidding for ever, and the
     * Eligible auto-enroll only takes RECOMMENDED ones. This creates the missing ads in the newest RUNNING
     * cost-per-sale campaign with the bid Ads Rule PMT wants for the listing. A listing with no PMT bid is left alone.
     *
     * @return array{success:int,failed:int,skipped:int,results:array<int,array<string,mixed>>,error?:string}
     */
    public function enrollMissingWithPmt(bool $dryRun = false, ?int $limit = null): array
    {
        $empty = ['success' => 0, 'failed' => 0, 'skipped' => 0, 'results' => []];
        if (! \App\Support\PmtCategoryBidRule::isOn('ebay1')) {
            $empty['error'] = 'Ads Rule PMT is off';

            return $empty;
        }

        $inCampaign = DB::table('ebay_campaign_ads')
            ->whereNotNull('campaign_id')->where('campaign_id', '!=', '')
            ->pluck('listing_id')->map(fn ($id) => (string) $id)->unique()->all();
        $inCampaign = array_flip($inCampaign);

        $listingIds = EbayMetric::query()
            ->whereRaw("UPPER(TRIM(COALESCE(listing_status, ''))) = 'ACTIVE'")
            ->whereRaw("COALESCE(sku, '') != ''")
            ->pluck('item_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->filter(fn ($id) => ! isset($inCampaign[$id]))
            ->values()
            ->all();
        if ($listingIds === []) {
            return $empty;
        }

        $wanted = app(\App\Services\EbayPmtPushService::class)->pmtWantedBids('ebay1', $listingIds);
        $todo = [];
        foreach ($listingIds as $lid) {
            $bid = $wanted[$lid]['bid'] ?? null;
            if ($bid === null || (float) $bid <= 0) {
                continue; // INV 0, no category value, ... : no ad is needed or wanted
            }
            $todo[$lid] = $bid;
        }
        if ($limit !== null && $limit > 0) {
            $todo = array_slice($todo, 0, $limit, true);
        }
        if ($todo === []) {
            return $empty;
        }

        try {
            $token = (new \App\Services\EbayApiService())->generateBearerToken();
        } catch (\Exception $e) {
            $empty['error'] = 'Token error: '.$e->getMessage();

            return $empty;
        }
        $campaign = $this->newestRunningCpsCampaign($token);
        if (! $campaign) {
            $empty['error'] = 'No RUNNING cost-per-sale campaign to enroll into.';

            return $empty;
        }

        $out = $empty;
        foreach ($todo as $lidKey => $bid) {
            $lid = (string) $lidKey; // array keys of numeric ids turn into ints: keep a string or MySQL compares it numerically with SKUs
            $sku = $this->skuForListing($lid);
            if ($dryRun) {
                $out['results'][] = ['listing_id' => $lid, 'sku' => $sku, 'status' => 'would_enroll', 'bid' => $bid.'%', 'reason' => $campaign['campaign_name']];
                $out['success']++;
                continue;
            }
            try {
                $resp = Http::withToken($token)
                    ->withHeaders(['Content-Type' => 'application/json'])
                    ->post("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaign['campaign_id']}/ad", [
                        'listingId' => (string) $lid,
                        'bidPercentage' => (string) $bid,
                    ]);
            } catch (\Exception $e) {
                $out['results'][] = ['listing_id' => $lid, 'sku' => $sku, 'status' => 'failed', 'reason' => $e->getMessage()];
                $out['failed']++;
                continue;
            }

            if ($resp->successful()) {
                $fields = [
                    'campaign_id' => $campaign['campaign_id'],
                    'campaign_name' => $campaign['campaign_name'],
                    'funding_strategy' => 'COST_PER_SALE',
                    'campaign_status' => 'RUNNING',
                    'bid_percentage' => (float) $bid,
                    'promote_with_ad' => 'AD_ALREADY_CREATED',
                    'ad_id' => $resp->json('adId'),
                    'updated_at' => now(),
                ];
                if (DB::table('ebay_campaign_ads')->where('listing_id', $lid)->exists()) {
                    DB::table('ebay_campaign_ads')->where('listing_id', $lid)->update($fields);
                } else {
                    DB::table('ebay_campaign_ads')->insert($fields + ['listing_id' => $lid, 'sku' => $sku, 'created_at' => now()]);
                }
                $out['results'][] = ['listing_id' => $lid, 'sku' => $sku, 'status' => 'enrolled', 'bid' => $bid.'%'];
                $out['success']++;
            } else {
                $msg = (string) ($resp->json()['errors'][0]['message'] ?? $resp->status());
                // Already has an ad on eBay: the next campaign sync brings it in and the PMT push sets its bid.
                $isSkip = stripos($msg, 'already exists') !== false || $this->isEndedOrInvalidListing($msg);
                $out['results'][] = ['listing_id' => $lid, 'sku' => $sku, 'status' => $isSkip ? 'skipped' : 'failed', 'reason' => $msg];
                $isSkip ? $out['skipped']++ : $out['failed']++;
            }
            usleep(200000);
        }

        return $out;
    }

    /** @return list<string> */
    private function eligibleListingIdsForAutoEnroll(): array
    {
        $liveIds = DB::table('ebay_campaign_ads')
            ->whereNotNull('campaign_id')
            ->where('campaign_id', '!=', '')
            ->whereRaw("UPPER(TRIM(COALESCE(campaign_status, ''))) IN ('RUNNING', 'PAUSED', 'SYSTEM_PAUSED')")
            ->pluck('listing_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $query = DB::table('ebay_campaign_ads as ca')
            ->leftJoin('ebay_metrics as em', 'em.item_id', '=', 'ca.listing_id')
            ->where('ca.promote_with_ad', 'RECOMMENDED')
            ->whereRaw("UPPER(TRIM(COALESCE(em.listing_status, ''))) = 'ACTIVE'")
            ->whereRaw("COALESCE(em.sku, ca.sku) IS NOT NULL")
            ->whereRaw("COALESCE(em.sku, ca.sku) != ''")
            ->whereRaw('COALESCE(em.ebay_price, ca.price) > 0')
            ->whereRaw('(SELECT ss.inv FROM shopify_skus ss WHERE ss.sku = COALESCE(em.sku, ca.sku) LIMIT 1) > 0');

        if ($liveIds !== []) {
            $query->whereNotIn('ca.listing_id', $liveIds);
        }

        return $query->distinct()
            ->pluck('ca.listing_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function skuForListing(string $listingId): string
    {
        $sku = EbayMetric::where('item_id', $listingId)->value('sku');
        if (trim((string) $sku) === '') {
            $sku = DB::table('ebay_campaign_ads')->where('listing_id', $listingId)->value('sku');
        }

        return trim((string) $sku);
    }

    /** @return array{campaign_id:string,campaign_name:string}|null */
    private function newestRunningCpsCampaign(string $token): ?array
    {
        $best = null;
        try {
            $offset = 0;
            $limit = 200;
            do {
                $data = Http::withToken($token)
                    ->get('https://api.ebay.com/sell/marketing/v1/ad_campaign', ['limit' => $limit, 'offset' => $offset])
                    ->json();
                $batch = $data['campaigns'] ?? [];
                $total = (int) ($data['total'] ?? 0);
                foreach ($batch as $c) {
                    $id = (string) ($c['campaignId'] ?? '');
                    if ($id === '' || ($c['fundingStrategy']['fundingModel'] ?? null) !== 'COST_PER_SALE'
                        || strtoupper((string) ($c['campaignStatus'] ?? '')) !== 'RUNNING') {
                        continue;
                    }
                    if ($best === null || (int) $id > (int) $best['campaign_id']) {
                        $best = ['campaign_id' => $id, 'campaign_name' => (string) ($c['campaignName'] ?? '')];
                    }
                }
                $offset += $limit;
            } while ($offset < $total && $batch !== []);
        } catch (\Exception $e) {
            // fall back to the local table below
        }
        if ($best) {
            return $best;
        }

        $row = DB::table('ebay_campaign_ads')
            ->where('funding_strategy', 'COST_PER_SALE')
            ->where('campaign_status', 'RUNNING')
            ->whereNotNull('campaign_id')
            ->orderByRaw('CAST(campaign_id AS UNSIGNED) DESC')
            ->first(['campaign_id', 'campaign_name']);

        return $row ? ['campaign_id' => (string) $row->campaign_id, 'campaign_name' => (string) $row->campaign_name] : null;
    }

    /** True when an eBay error message indicates the listing has ended / is invalid. */
    private function isEndedOrInvalidListing(string $msg): bool
    {
        $m = strtolower($msg);
        return str_contains($m, 'has ended')
            || str_contains($m, 'is invalid')
            || str_contains($m, 'invalid or has ended')
            || str_contains($m, 'no longer active');
    }

    /** Parsed ebay1 SBID rule with defaults for missing keys. */
    private function sbidRuleConfig(): array
    {
        $rule = DB::table('ebay_sbid_rules')->where('key', 'ebay1')->first();
        $data = $rule ? (json_decode($rule->rule, true) ?: []) : $this->defaultRule();
        if (!isset($data['l7_views_threshold'])) {
            $data['l7_views_threshold'] = 70;
        }
        if (!isset($data['l30_sold_es_bid_max'])) {
            $data['l30_sold_es_bid_max'] = 0;
        }

        return $data;
    }

    /** True when S Bid should fall back to raw ES Bid (suggested_bid). */
    private function shouldUseEsBid(float $l30Sold, float $l7Views, array $rule): bool
    {
        $l30Max = (float) ($rule['l30_sold_es_bid_max'] ?? 0);
        $l7Thr  = (float) ($rule['l7_views_threshold'] ?? 70);

        return $l30Sold <= $l30Max || $l7Views < $l7Thr;
    }

    private function defaultRule(): array
    {
        return [
            'l7_views_threshold'    => 70,
            'l30_sold_es_bid_max'   => 0,
            'bands' => [
                ['scvr_max' => 4,    'bid' => 10.1, 'label' => 'Red',    'color' => '#dc3545'],
                ['scvr_max' => 7,    'bid' => 8.1,  'label' => 'Yellow', 'color' => '#ffc107'],
                ['scvr_max' => 13,   'bid' => 5.1,  'label' => 'Green',  'color' => '#198754'],
                ['scvr_max' => 9999, 'bid' => 2.1,  'label' => 'Pink',   'color' => '#e83e8c'],
            ]
        ];
    }

    /**
     * Missing ads: listing is not in any campaign, has a SKU match, a price, and inv > 0.
     */
    protected function cbidNullInStockCount(): int
    {
        return $this->missingAdsCountFor('ebay_campaign_ads', 'ebay_metrics');
    }

    /**
     * The Status column / dropdown bucket of an ad row (ca = ebay_campaign_ads, em = ebay_metrics):
     * RUNNING; INACTIVE (paused, system paused and inactive campaigns); ENDED (ended campaign or ended listing);
     * NO_CAMPAIGN (everything else). Each row is in exactly one bucket, so the counts add up.
     */
    private static function statusBucketSql(): string
    {
        $status = "UPPER(TRIM(COALESCE(ca.campaign_status, '')))";
        $listing = "UPPER(TRIM(COALESCE(em.listing_status, '')))";

        return "(CASE"
            ." WHEN {$status} = 'RUNNING' THEN 'RUNNING'"
            ." WHEN {$status} IN ('PAUSED', 'SYSTEM_PAUSED', 'INACTIVE') THEN 'INACTIVE'"
            ." WHEN {$status} = 'ENDED' OR {$listing} IN ('ENDED', 'INACTIVE', 'UNSOLD', 'COMPLETED', 'SOLD') THEN 'ENDED'"
            ." ELSE 'NO_CAMPAIGN' END)";
    }

    /**
     * This page reads ebay_campaign_ads, which `ebay:sync-campaign-listings` fills once a day (20:30 IST), and its
     * eligible step only keeps listings the Recommendation API answers for. A listing eBay just pulled into
     * ebay_metrics therefore stayed off the page (and off the Missing Ad badge) until the next sync, or for good.
     * Add every live listing that has no row yet as a no-campaign row. promote_with_ad = UNDETERMINED until the next
     * sync's recommendation refresh sets the real value (so it is not counted as Eligible by guess).
     */
    private function addNewListingsMissingFromAds(): void
    {
        try {
            $ended = "'".implode("','", \App\Support\Marketplace\EbayListingEnded::STATUSES)."'";
            $hasStatus = Schema::hasColumn('ebay_metrics', 'listing_status');

            $query = DB::table('ebay_metrics as em')
                ->whereNotNull('em.item_id')
                ->where('em.item_id', '!=', '')
                ->whereNotExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('ebay_campaign_ads as ca')
                        ->whereColumn('ca.listing_id', 'em.item_id');
                });
            if ($hasStatus) {
                $query->whereRaw("UPPER(TRIM(COALESCE(em.listing_status, ''))) NOT IN ({$ended}, 'MISSING', 'NOT_LISTED')");
            }

            $query->orderBy('em.id')->select('em.item_id', 'em.sku', 'em.ebay_price');

            // Inserted rows drop out of the NOT EXISTS set, so re-read the first page instead of paging by offset.
            for ($guard = 0; $guard < 100; $guard++) {
                $metrics = (clone $query)->limit(500)->get();
                if ($metrics->isEmpty()) {
                    break;
                }
                $now = now();
                $rows = [];
                foreach ($metrics as $m) {
                    $rows[(string) $m->item_id] = [
                        'campaign_id' => null,
                        'campaign_name' => null,
                        'funding_strategy' => null,
                        'campaign_status' => null,
                        'ad_id' => null,
                        'listing_id' => (string) $m->item_id,
                        'sku' => $m->sku,
                        'bid_percentage' => null,
                        'suggested_bid' => null,
                        'price' => $m->ebay_price,
                        'promote_with_ad' => 'UNDETERMINED',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('ebay_campaign_ads')->insert(array_values($rows));
            }
        } catch (\Throwable $e) {
            \Log::warning('eBay campaign-ads: adding new listings failed: '.$e->getMessage());
        }
    }

    /**
     * LT O CVR (same as the eBay tabulator and Amazon): (L30 + L31-60 units) ÷ (L30 views + prior-30-day views) × 100.
     * Prior views are the rolling-30-day views saved in the daily snapshot of 30 days ago.
     *
     * @param  iterable<object>  $data
     */
    private function attachLtoCvr($data): void
    {
        $prior = EbayLtoCvr::priorViewsBySku();
        foreach ($data as $row) {
            $key = \App\Models\ShopifySku::normalizeSkuForShopifyLookup((string) ($row->resolved_sku ?? ''));
            $row->views_prior = $prior[$key] ?? null;
            // No ebay_metrics row (ended / unmatched listing): no live views, so no LT O CVR.
            $row->lt_o_cvr = $row->views === null ? null : EbayLtoCvr::compute(
                (float) ($row->ebay_l30 ?? 0),
                (float) ($row->ebay_l60 ?? 0),
                (float) ($row->views ?? 0),
                $row->views_prior
            );
        }
    }

    /**
     * Relist health panel: summary (counts per problem type, last good reconciliation, warnings), or the open items of
     * one type (?type=GHOST_ROW|MISSING_SKU|OLD_RUNNING_ON_INACTIVE|NEW_LISTING_NO_CAMPAIGN). Read only.
     */
    public function relistHealth(Request $request)
    {
        $dash = new \App\Services\EbayAds\EbayAdsReconcileDashboard('ebay1');
        $type = (string) $request->query('type', '');
        if ($type !== '') {
            if (! array_key_exists($type, \App\Services\EbayAds\EbayAdsReconcileDashboard::TYPES)) {
                return response()->json(['error' => 'Unknown type'], 422);
            }

            return response()->json($dash->items($type, (int) $request->query('limit', 500)));
        }

        return response()->json($dash->summary());
    }

    /** "Run now": queue one reconciliation (never writes to eBay). The job is unique per account + mode. */
    public function relistHealthRun(Request $request)
    {
        $mode = $request->input('mode') === 'full' ? 'full' : 'incremental';
        \App\Jobs\ReconcileEbayCampaignAdsJob::dispatch('ebay1', $mode);

        return response()->json(['queued' => true, 'mode' => $mode]);
    }

    public function getData(Request $request)
    {
        EbayCampaignEndedListingRemap::remapEndedRows('ebay_campaign_ads');
        $this->addNewListingsMissingFromAds();

        $query = DB::table('ebay_campaign_ads as ca')
            ->leftJoin('ebay_metrics as em', 'em.item_id', '=', 'ca.listing_id')
            ->select(
                'ca.*',
                // Use SKU from ebay_metrics if matched, fallback to listing_id
                DB::raw("COALESCE(em.sku, ca.sku, ca.listing_id) as resolved_sku"),
                DB::raw("CASE WHEN COALESCE(em.sku, ca.sku) IS NOT NULL AND COALESCE(em.sku, ca.sku) != '' THEN 1 ELSE 0 END as sku_matched"),
                DB::raw("COALESCE(em.ebay_price, ca.price) as metric_price"),
                'em.views',
                'em.l7_views',
                'em.ebay_l30',
                'em.ebay_l60',
                'em.listing_status',
                // Dilution inputs (from shopify_skus, matched by sku). Correlated subqueries
                // avoid row multiplication and keep every ad row visible even when unmatched.
                // DIL = (quantity / inv) * 100  — quantity = L30 sold, inv = stock on hand.
                DB::raw("(SELECT ss.inv FROM shopify_skus ss WHERE ss.sku = COALESCE(em.sku, ca.sku) LIMIT 1) as shopify_inv"),
                DB::raw("(SELECT ss.quantity FROM shopify_skus ss WHERE ss.sku = COALESCE(em.sku, ca.sku) LIMIT 1) as shopify_qty")
            );

        if ($request->filled('funding_strategy')) {
            $query->where('ca.funding_strategy', $request->funding_strategy);
        }
        if ($request->filled('promote_with_ad')) {
            $promote = $request->promote_with_ad;
            if ($promote === '__NONE__') {
                $query->where(function ($q) {
                    $q->whereNull('ca.promote_with_ad')
                      ->orWhere('ca.promote_with_ad', '');
                });
            } elseif ($promote === 'RECOMMENDED') {
                $query->where(function ($q) {
                    $q->where('ca.promote_with_ad', 'RECOMMENDED')
                        ->orWhere(function ($q2) {
                            $q2->whereNull('ca.promote_with_ad')
                                ->orWhere('ca.promote_with_ad', '');
                        });
                })
                ->whereRaw("UPPER(TRIM(COALESCE(em.listing_status, ''))) = 'ACTIVE'")
                ->where(function ($q) {
                    $q->whereNull('ca.campaign_id')
                        ->orWhere('ca.campaign_id', '')
                        ->orWhereRaw("UPPER(TRIM(COALESCE(ca.campaign_status, ''))) IN ('ENDED', 'INACTIVE')");
                })
                ->whereNotExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('ebay_campaign_ads as live')
                        ->whereColumn('live.listing_id', 'ca.listing_id')
                        ->whereNotNull('live.campaign_id')
                        ->where('live.campaign_id', '!=', '')
                        ->whereRaw("UPPER(TRIM(COALESCE(live.campaign_status, ''))) IN ('RUNNING', 'PAUSED', 'SYSTEM_PAUSED')");
                });
            } elseif ($promote === 'AD_ALREADY_CREATED') {
                $query->where(function ($q) {
                    $q->where('ca.promote_with_ad', 'AD_ALREADY_CREATED')
                        ->orWhereRaw("UPPER(TRIM(COALESCE(ca.campaign_status, ''))) IN ('RUNNING', 'PAUSED', 'SYSTEM_PAUSED')");
                });
            } else {
                $query->where('ca.promote_with_ad', $promote);
            }
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('em.sku', 'like', "%{$search}%")
                  ->orWhere('ca.listing_id', 'like', "%{$search}%")
                  ->orWhere('ca.campaign_name', 'like', "%{$search}%");
            });
        }

        // Counts beside the Status dropdown: every other filter applies, the Status filter itself does not.
        $bucket = self::statusBucketSql();
        $statusCounts = ['RUNNING' => 0, 'INACTIVE' => 0, 'ENDED' => 0, 'NO_CAMPAIGN' => 0];
        foreach ((clone $query)->select(DB::raw($bucket.' as status_bucket'), DB::raw('COUNT(*) as c'))->groupBy('status_bucket')->get() as $bucketRow) {
            $statusCounts[(string) $bucketRow->status_bucket] = (int) $bucketRow->c;
        }

        if ($request->filled('campaign_status')) {
            $status = strtoupper(trim((string) $request->campaign_status));
            if ($status === 'PAUSED' || $status === 'SYSTEM_PAUSED') {
                $status = 'INACTIVE'; // paused campaigns are shown, and filtered, as INACTIVE
            }
            if (in_array($status, ['RUNNING', 'INACTIVE', 'ENDED', 'NO_CAMPAIGN'], true)) {
                $query->whereRaw($bucket.' = ?', [$status]);
            }
        }

        $total = (clone $query)->count();
        // Live ads first (RUNNING, then paused), then listings with no campaign yet, ended ads last.
        // Plain id DESC put the newest no-campaign / ended rows on top, so the page looked like it had no ads.
        $data  = $query
            ->orderByRaw("CASE {$bucket} WHEN 'RUNNING' THEN 0 WHEN 'INACTIVE' THEN 1 WHEN 'NO_CAMPAIGN' THEN 2 ELSE 3 END")
            ->orderBy('ca.id', 'desc')
            ->get();
        $this->fillSkuFromHistory($data);
        CpMasterDil::hydrate($data);
        EbayYesterdaySpend::attachToCampaignRows($data);
        EbayListingReportHistory::attachToRows($data);
        $this->attachLtoCvr($data);
        \App\Support\EbayPmtRowInputs::attach($data, 'ebay1');
        return response()->json([
            'status_counts' => $statusCounts,
            'total' => $total,
            'data'  => $data,
        ]);
    }

    /**
     * An ad whose listing id is no longer in ebay_metrics (the listing ended or was relisted under a new id) has
     * no SKU in the join, so the SKU column showed the listing id. Look the SKU up from where that listing id was
     * seen with a SKU: past orders, the eBay data pull, the stored item specifics and Listing Manager drafts.
     * Such rows stay sku_matched = 0 (they are not live listings), but show the SKU and get its Dil / INV.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     */
    private function fillSkuFromHistory($rows): void
    {
        $ids = [];
        foreach ($rows as $row) {
            if ((int) ($row->sku_matched ?? 0) !== 1) {
                $id = trim((string) ($row->listing_id ?? ''));
                if ($id !== '') {
                    $ids[$id] = true;
                }
            }
        }
        if ($ids === []) {
            return;
        }

        // [table, item id column, sku column]
        $sources = [
            ['ebay_order_items', 'item_id', 'sku'],
            ['fetch_api_for_ebay_data_metric_data', 'item_id', 'sku'],
            ['ebay1_item_specifics', 'item_id', 'sku'],
            ['listing_manager_channel_drafts', 'external_listing_id', 'seller_sku'],
        ];
        $found = [];
        foreach (array_chunk(array_keys($ids), 500) as $chunk) {
            foreach ($sources as [$table, $idCol, $skuCol]) {
                try {
                    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $idCol) || ! Schema::hasColumn($table, $skuCol)) {
                        continue;
                    }
                    $left = array_values(array_filter($chunk, static fn ($id) => ! isset($found[$id])));
                    if ($left === []) {
                        break;
                    }
                    $hits = DB::table($table)
                        ->whereIn($idCol, $left)
                        ->whereNotNull($skuCol)
                        ->where($skuCol, '!=', '')
                        ->select($idCol.' as lid', $skuCol.' as s')
                        ->distinct()
                        ->get();
                    foreach ($hits as $hit) {
                        $lid = (string) $hit->lid;
                        if (! isset($found[$lid])) {
                            $found[$lid] = trim((string) $hit->s);
                        }
                    }
                } catch (\Throwable $e) {
                    // a missing table or column just means that source has nothing to add
                }
            }
        }

        foreach ($rows as $row) {
            $id = trim((string) ($row->listing_id ?? ''));
            if ((int) ($row->sku_matched ?? 0) !== 1 && $id !== '' && ($found[$id] ?? '') !== '') {
                $row->resolved_sku = $found[$id];
                $row->sku_from_history = 1;
            }
        }
    }

    /**
     * Daily clicks, ad spend, and sales from ebay_general_reports for one listing.
     */
    public function listingReportHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 0) {
            $days = 30;
        }

        return response()->json(EbayListingReportHistory::series(
            (string) $request->input('listing_id', ''),
            $days
        ));
    }

    public function ySpendHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 0) {
            $days = 30;
        }

        return response()->json(EbayYesterdaySpend::history(
            (string) $request->input('sku', ''),
            (string) $request->input('listing_id', ''),
            (string) $request->input('campaign_id', ''),
            (string) $request->input('funding', ''),
            (string) $request->input('mode', 'sku'),
            $days
        ));
    }

    /**
     * Single eBay row for /advertisement-master — KW + PMT combined from daily
     * ebay_priority_reports and ebay_general_reports (31-day window).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdvertisementMasterChannelRows(): array
    {
        $kwMetrics = $this->advertisementMasterKwMetrics();
        $pmtMetrics = $this->advertisementMasterPmtMetrics();

        return [
            self::advertisementMasterMetricRow('eBay', 'ebay', (object) [
                'spend'  => $kwMetrics['spend'] + $pmtMetrics['spend'],
                'clicks' => $kwMetrics['clicks'] + $pmtMetrics['clicks'],
                'sold'   => $kwMetrics['sold'] + $pmtMetrics['sold'],
                'sales'  => $kwMetrics['sales'] + $pmtMetrics['sales'],
                'active' => $this->advertisementMasterActiveCount('ebay_priority_reports', 'ebay_campaign_ads'),
            ], false),
        ];
    }

    /**
     * Active (RUNNING) eBay campaigns: keyword (CPC) campaigns from the priority-report
     * L30 rows plus promoted (CPS / COST_PER_SALE) campaigns from the campaign-ads table.
     * Defensive column/table checks keep it at 0 rather than erroring if a schema differs.
     */
    protected function advertisementMasterActiveCount(string $priorityTable, string $campaignAdsTable): int
    {
        $kw = 0;
        if (Schema::hasTable($priorityTable)
            && Schema::hasColumn($priorityTable, 'campaignStatus')
            && Schema::hasColumn($priorityTable, 'campaign_id')) {
            $kw = (int) DB::table($priorityTable)
                ->whereRaw("UPPER(TRIM(report_range)) = 'L30'")
                ->whereRaw("UPPER(TRIM(campaignStatus)) = 'RUNNING'")
                ->whereNotNull('campaign_id')
                ->distinct()
                ->count('campaign_id');
        }

        $pmt = 0;
        if (Schema::hasTable($campaignAdsTable)
            && Schema::hasColumn($campaignAdsTable, 'campaign_status')
            && Schema::hasColumn($campaignAdsTable, 'campaign_id')) {
            $q = DB::table($campaignAdsTable)
                ->whereRaw("UPPER(TRIM(campaign_status)) = 'RUNNING'")
                ->whereNotNull('campaign_id');
            if (Schema::hasColumn($campaignAdsTable, 'funding_strategy')) {
                $q->where('funding_strategy', 'COST_PER_SALE');
            }
            $pmt = (int) $q->distinct()->count('campaign_id');
        }

        return $kw + $pmt;
    }

    /**
     * eBay L30 store sales from marketplace_daily_metrics (Channel Master source).
     */
    public static function advertisementMasterNetSales(): float
    {
        try {
            $metrics = EbayChannelMetricsService::latestDailyMetrics('eBay');

            return round((float) ($metrics?->total_sales ?? 0), 2);
        } catch (\Throwable $e) {
            \Log::warning('Advertisement Master eBay net sales lookup failed: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * @return array{spend: float, clicks: int, sold: int, sales: float}
     */
    protected function advertisementMasterKwMetrics(): array
    {
        return $this->advertisementMasterReportMetrics('ebay_priority_reports', 'kw');
    }

    /**
     * @return array{spend: float, clicks: int, sold: int, sales: float}
     */
    protected function advertisementMasterPmtMetrics(): array
    {
        return $this->advertisementMasterReportMetrics('ebay_general_reports', 'pmt');
    }

    /**
     * @return array{spend: float, clicks: int, sold: int, sales: float}
     */
    private function advertisementMasterReportMetrics(string $table, string $type): array
    {
        $empty = ['spend' => 0.0, 'clicks' => 0, 'sold' => 0, 'sales' => 0.0];

        if (! Schema::hasTable($table)) {
            return $empty;
        }

        $startDate = now()->subDays(31)->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        if ($type === 'kw') {
            $row = DB::table($table)
                ->where('report_range', '>=', $startDate)
                ->where('report_range', '<=', $endDate)
                ->where('report_range', 'NOT LIKE', 'L%')
                ->selectRaw('COALESCE(SUM(cpc_clicks), 0) as clicks')
                ->selectRaw('COALESCE(SUM(REPLACE(REPLACE(cpc_sale_amount_payout_currency, "USD ", ""), ",", "")), 0) as sales')
                ->selectRaw('COALESCE(SUM(cpc_attributed_sales), 0) as sold')
                ->selectRaw('COALESCE(SUM(REPLACE(REPLACE(cpc_ad_fees_payout_currency, "USD ", ""), ",", "")), 0) as spend')
                ->first();
        } else {
            $row = DB::table($table)
                ->where('report_range', '>=', $startDate)
                ->where('report_range', '<=', $endDate)
                ->where('report_range', 'NOT LIKE', 'L%')
                ->selectRaw('COALESCE(SUM(clicks), 0) as clicks')
                ->selectRaw('COALESCE(SUM(REPLACE(REPLACE(sale_amount, "USD ", ""), ",", "")), 0) as sales')
                ->selectRaw('COALESCE(SUM(sales), 0) as sold')
                ->selectRaw('COALESCE(SUM(REPLACE(REPLACE(ad_fees, "USD ", ""), ",", "")), 0) as spend')
                ->first();
        }

        if ($row === null) {
            return $empty;
        }

        return [
            'spend'  => round((float) ($row->spend ?? 0), 2),
            'clicks' => (int) round((float) ($row->clicks ?? 0)),
            'sold'   => (int) round((float) ($row->sold ?? 0)),
            'sales'  => round((float) ($row->sales ?? 0), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function advertisementMasterMetricRow(string $channel, string $source, ?object $row, bool $isSubRow = false): array
    {
        $spend  = (float) ($row->spend ?? 0);
        $clicks = (float) ($row->clicks ?? 0);
        $sold   = (float) ($row->sold ?? 0);
        $sales  = (float) ($row->sales ?? 0);

        return [
            'channel'     => $channel,
            'channel_key' => $channel,
            'source'      => $source,
            'spend'       => round($spend, 2),
            'clicks'      => (int) round($clicks),
            'sold'        => (int) round($sold),
            'sales'       => round($sales, 2),
            'cvr'         => $clicks > 0 ? round(($sold / $clicks) * 100, 1) : 0,
            'acos'        => $sales > 0
                ? round(($spend / $sales) * 100, 0)
                : ($spend > 0 ? 100 : 0),
            'tcos'        => 0,
            'active'      => (int) ($row->active ?? 0),
            'is_sub_row'  => $isSubRow,
            'marketplace' => 'ebay',
        ];
    }
}
