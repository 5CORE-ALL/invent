<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ProcessesUpdatesInChunks;
use App\Models\Ebay2Metric;
use App\Services\EbayPmtPushService;
use App\Services\Ebay2ApiService;
use App\Support\EbayBidPercentage;
use App\Support\EbayCampaignAdLiveBid;
use App\Services\EbayAds\EbayAdSkuFallback;
use App\Support\Marketplace\EbayCampaignAdMirrorRules;
use App\Support\Marketplace\EbayCampaignEndedListingRemap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

/**
 * eBay 2 — same pattern as `ebay:sync-campaign-listings` but for the second
 * eBay account (EBAY2_APP_ID / EBAY2_CERT_ID / EBAY2_REFRESH_TOKEN).
 *
 * Fetches ALL eBay 2 campaign ads directly from eBay Marketing API +
 * suggested-bid/promote-with-ad info from Recommendation API, and inserts
 * every listing into `ebay2_campaign_ads` (default connection).
 *
 * NO product_master matching — just raw insert of all ad listings.
 */
class SyncEbay2CampaignListings extends Command
{
    use ProcessesUpdatesInChunks;

    protected $signature   = 'ebay2:sync-campaign-listings {--dry-run : Show what would be inserted without writing} {--chunk= : Override DB write chunk size (default from cron-monitor config)}';
    protected $description = 'Sync ALL eBay 2 campaign ad listings into ebay2_campaign_ads (no product_master filter)';

    public function handle()
    {
        $dryRun = $this->option('dry-run');

        if ($dryRun) {
            $this->warn('=== DRY RUN — nothing written ===');
        }

        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info('🔄 eBay 2 Campaign Ads Sync → ebay2_campaign_ads');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        $token = $this->getToken();
        if (!$token) {
            $this->error('Failed to get eBay 2 access token.');
            return 1;
        }
        $this->info('✓ eBay 2 token obtained');

        // Fetch ALL campaigns (paginated)
        $this->info('Fetching all eBay 2 campaigns...');
        $campaigns = $this->fetchAllCampaigns($token);
        $this->info('Found ' . count($campaigns) . ' campaigns.');
        $this->line('');

        $inserted = 0;
        $updated  = 0;
        $skipped  = 0;
        $liveCampaignIds = [];
        $seenAds = [];

        // item_id => SKU for every metrics row that maps to exactly ONE SKU. Campaign ads come from eBay without a SKU;
        // stamping it here while the listing is live is what lets a later relist be matched to its old ad row (the relist
        // reconciler needs the old id -> SKU link). An item id with two SKUs is ambiguous and is left for the reconciler.
        $skuByItem = [];
        $ambiguous = [];
        foreach (DB::table('ebay_2_metrics')
            ->whereNotNull('item_id')->where('item_id', '!=', '')
            ->whereNotNull('sku')->where('sku', '!=', '')
            ->select('item_id', 'sku')->get() as $m) {
            $item = (string) $m->item_id;
            $sku = trim((string) $m->sku);
            if (isset($skuByItem[$item]) && strcasecmp($skuByItem[$item], $sku) !== 0) {
                $ambiguous[$item] = true;
            }
            $skuByItem[$item] = $sku;
        }
        $skuByItem = array_diff_key($skuByItem, $ambiguous);
        $stampSku = \Illuminate\Support\Facades\Schema::hasColumn('ebay2_campaign_ads', 'sku');
        if (! $stampSku) {
            $skuByItem = [];
        }
        // Listings that are live now: an ARCHIVED ad on any other listing is a dead record, not an ad (see EbayCampaignAdMirrorRules).
        $liveItems = EbayCampaignAdMirrorRules::liveItems('ebay_2_metrics');
        $archivedSkipped = 0;

        foreach ($campaigns as $campaign) {
            $campaignId     = $campaign['campaignId']     ?? null;
            $campaignName   = $campaign['campaignName']   ?? '';
            $campaignStatus = $campaign['campaignStatus'] ?? '';
            $funding        = $campaign['fundingStrategy']['fundingModel'] ?? null;

            if (!$campaignId) continue;

            $this->line("📋 {$campaignName} | {$funding} | {$campaignStatus}");

            // Fetch ALL ads in this campaign (paginated)
            $ads = $this->fetchAllAds($token, $campaignId);

            // What eBay really has in this campaign (only when every page came back ok): feeds the stale-row retirement below.
            $liveCampaignIds[] = (string) $campaignId;
            if ($this->adsFetchOk) {
                $seenAds[(string) $campaignId] = [];
                foreach ($ads as $liveAd) {
                    $liveListing = (string) ($liveAd['listingId'] ?? '');
                    if ($liveListing !== '') {
                        $seenAds[(string) $campaignId][$liveListing] = true;
                    }
                }
            }

            // Do not mirror ARCHIVED ads of listings that are not live (they were counted as "seen" above, so the stale-row
            // retirement leaves them to the audited relist reconciler instead of mass-deleting them here).
            $mirrorable = [];
            foreach ($ads as $liveAd) {
                if (EbayCampaignAdMirrorRules::skipsMirror($liveAd, isset($liveItems[(string) ($liveAd['listingId'] ?? '')]))) {
                    $archivedSkipped++;
                    continue;
                }
                $mirrorable[] = $liveAd;
            }
            $ads = $mirrorable;

            if (empty($ads)) {
                $this->line('   → No ads.');
                continue;
            }

            $this->line('   → ' . count($ads) . ' ads');

            // An ad on a listing the metrics table does not have would be inserted without a SKU: ask the item-id history
            // and the order / push tables (unambiguous answers only).
            if ($stampSku && ! $dryRun) {
                $needSku = [];
                foreach ($ads as $a) {
                    $item = (string) ($a['listingId'] ?? '');
                    if ($item !== '' && ! isset($skuByItem[$item])) {
                        $needSku[] = $item;
                    }
                }
                if ($needSku !== []) {
                    $skuByItem += EbayAdSkuFallback::resolve('ebay2', $needSku);
                }
            }

            $dbChunkSize = $this->monitoredChunkSize();
            foreach (array_chunk($ads, $dbChunkSize) as $adChunk) {
                if ($dryRun) {
                    foreach ($adChunk as $ad) {
                        $listingId = (string) ($ad['listingId'] ?? '');
                        if (!$listingId) {
                            continue;
                        }
                        $adId = (string) ($ad['adId'] ?? '');
                        $this->line("      listing_id={$listingId} | adId={$adId} | bid=".EbayCampaignAdLiveBid::logLabel($ad));
                    }
                    continue;
                }

                $chunkStats = DB::transaction(function () use ($adChunk, $campaignId, $campaignName, $funding, $campaignStatus, $skuByItem) {
                    $ins = 0;
                    $upd = 0;
                    $skip = 0;
                    foreach ($adChunk as $ad) {
                        $listingId = (string) ($ad['listingId'] ?? '');
                        $adId = (string) ($ad['adId'] ?? '');
                        if (!$listingId) {
                            continue;
                        }
                        $this->line("      listing_id={$listingId} | adId={$adId} | bid=".EbayCampaignAdLiveBid::logLabel($ad));
                        try {
                            $exists = DB::table('ebay2_campaign_ads')
                                ->where('listing_id', $listingId)
                                ->where('campaign_id', (string) $campaignId)
                                ->exists();
                            $row = EbayCampaignAdLiveBid::applyToRow([
                                'campaign_id' => (string) $campaignId,
                                'campaign_name' => $campaignName,
                                'funding_strategy' => $funding,
                                'campaign_status' => $campaignStatus,
                                'ad_id' => $adId ?: null,
                                'listing_id' => $listingId,
                                'updated_at' => now(),
                            ], $ad);
                            if (($skuByItem[$listingId] ?? '') !== '') {
                                $row['sku'] = $skuByItem[$listingId];
                            }
                            if ($exists) {
                                DB::table('ebay2_campaign_ads')
                                    ->where('listing_id', $listingId)
                                    ->where('campaign_id', (string) $campaignId)
                                    ->update($row);
                                $upd++;
                            } else {
                                $row['created_at'] = now();
                                DB::table('ebay2_campaign_ads')->insert($row);
                                $ins++;
                            }
                        } catch (\Exception $e) {
                            $this->error('      ❌ DB: '.$e->getMessage());
                            $skip++;
                        }
                    }

                    return compact('ins', 'upd', 'skip');
                });
                $inserted += $chunkStats['ins'];
                $updated += $chunkStats['upd'];
                $skipped += $chunkStats['skip'];
            }
        }

        if ($archivedSkipped > 0) {
            $this->line("ℹ️  Skipped {$archivedSkipped} ARCHIVED ad(s) of listings that are not live (not mirrored).");
        }

        if (!$dryRun) {
            $retired = \App\Support\Marketplace\EbayCampaignAdsStaleRetire::retire('ebay2_campaign_ads', $seenAds, $liveCampaignIds, $this->campaignsOk);
            if ($retired > 0) {
                $this->info("🧹 Retired {$retired} ad row(s) eBay no longer has (deleted, or kept as a no-campaign row when it was the only row of its listing).");
            }
            $remapped = EbayCampaignEndedListingRemap::remapEndedRows('ebay2_campaign_ads', Ebay2Metric::class);
            if ($remapped > 0) {
                $this->info("🔄 Remapped {$remapped} ENDED campaign-ad row(s) to a newer live listing id.");
            }
        }

        // ── Step 2: Fetch eligible non-campaign listings from ebay2_metrics ──
        if (!$dryRun) {
            $this->line('');
            $this->info('🔍 Fetching eligible eBay 2 listings not yet in any campaign...');

            try {
                // Get all listing_ids already in our table
                $existingIds = DB::table('ebay2_campaign_ads')
                    ->pluck('listing_id')
                    ->map(fn($id) => (string)$id)
                    ->toArray();

                $existingLookup = array_fill_keys($existingIds, true);
                $dbChunkSize = $this->monitoredChunkSize();
                $eligibleInserted = 0;
                $eligibleFound = 0;
                $pendingDbRows = [];

                $flushEligible = function () use (&$pendingDbRows, &$eligibleInserted) {
                    if ($pendingDbRows === []) {
                        return;
                    }
                    DB::transaction(function () use (&$pendingDbRows, &$eligibleInserted) {
                        foreach ($pendingDbRows as $row) {
                            DB::table('ebay2_campaign_ads')->updateOrInsert(
                                ['listing_id' => $row['listing_id'], 'campaign_id' => null],
                                $row
                            );
                            $eligibleInserted++;
                        }
                    });
                    $pendingDbRows = [];
                };

                Ebay2Metric::query()
                    ->whereNotNull('item_id')
                    ->select('id', 'item_id', 'sku', 'ebay_price')
                    ->orderBy('id')
                    ->chunkById($dbChunkSize, function ($metrics) use (
                        $existingLookup,
                        $token,
                        $dbChunkSize,
                        &$pendingDbRows,
                        &$eligibleFound,
                        $flushEligible
                    ) {
                        $notInCampaign = $metrics->filter(
                            fn ($m) => ! isset($existingLookup[(string) $m->item_id])
                        )->values();
                        $eligibleFound += $notInCampaign->count();

                        foreach ($notInCampaign->chunk(20) as $chunk) {
                            $ids = $chunk->pluck('item_id')->map(fn ($id) => (string) $id)->values()->toArray();
                            try {
                                $resp = Http::withToken($token)
                                    ->withHeaders([
                                        'X-EBAY-C-MARKETPLACE-ID' => 'EBAY-US',
                                        'Content-Type' => 'application/json',
                                    ])
                                    ->post('https://api.ebay.com/sell/recommendation/v1/find?filter=recommendationTypes:{AD}&limit=20',
                                        ['listingIds' => $ids]);

                                foreach ($resp->json()['listingRecommendations'] ?? [] as $rec) {
                                    $lid = (string) ($rec['listingId'] ?? '');
                                    $promoteStatus = $rec['marketing']['ad']['promoteWithAd'] ?? null;
                                    $bidPercs = $rec['marketing']['ad']['bidPercentages'] ?? [];
                                    if (!$lid) {
                                        continue;
                                    }
                                    $suggestedBid = EbayBidPercentage::maximumSuggested($bidPercs);
                                    $metric = $chunk->first(fn ($m) => (string) $m->item_id === $lid);
                                    $sku = $metric ? $metric->sku : null;
                                    $price = $metric ? $metric->ebay_price : null;
                                    $this->line("  → listing_id={$lid} | sku={$sku} | promote={$promoteStatus} | es_bid={$suggestedBid}%");
                                    $pendingDbRows[] = [
                                        'campaign_id' => null,
                                        'campaign_name' => null,
                                        'funding_strategy' => null,
                                        'campaign_status' => null,
                                        'ad_id' => null,
                                        'listing_id' => $lid,
                                        'sku' => $sku,
                                        'bid_percentage' => null,
                                        'suggested_bid' => $suggestedBid,
                                        'price' => $price,
                                        'promote_with_ad' => $promoteStatus,
                                        'updated_at' => now(),
                                        'created_at' => now(),
                                    ];
                                    if (count($pendingDbRows) >= $dbChunkSize) {
                                        $flushEligible();
                                    }
                                }
                            } catch (\Exception $e) {
                                $this->warn('  ⚠ Eligible fetch error: '.$e->getMessage());
                            }
                            usleep(200000);
                        }
                    });

                $flushEligible();
                $this->info("Found {$eligibleFound} listings not in any eBay 2 campaign.");
                $this->info("✅ Eligible listings inserted/updated: {$eligibleInserted}");
            } catch (\Exception $e) {
                $this->warn('⚠ Skipping eligible-listings step (ebay_2_metrics not accessible): ' . $e->getMessage());
            }

            // ebay_2_metrics can miss listings that already live in
            // ebay2_campaign_ads (the /ebay2/campaign-ads join source). Those Eligible
            // listings never appear on the page and cannot be enrolled.
            $localInserted = $this->insertEligibleFromLocalMetrics($token);
            if ($localInserted > 0) {
                $this->info("✅ Eligible listings from ebay_2_metrics inserted/updated: {$localInserted}");
            }
        }

        // ── Step 3: Fetch suggested_bid for all listings (batch 20 per API call) ──
        if (!$dryRun) {
            $this->line('');
            $this->info('🔍 Fetching suggested bids from Recommendation API (batches of 20)...');

            $allListingIds = DB::table('ebay2_campaign_ads')
                ->whereNotNull('listing_id')
                ->pluck('listing_id')
                ->unique()
                ->values()
                ->toArray();

            $chunks = array_chunk($allListingIds, 20); // API page size unchanged
            $dbChunkSize = $this->monitoredChunkSize();
            $bidCount = 0;
            $pendingBidUpdates = [];

            $flushBids = function () use (&$pendingBidUpdates, &$bidCount) {
                if ($pendingBidUpdates === []) {
                    return;
                }
                DB::transaction(function () use (&$pendingBidUpdates, &$bidCount) {
                    foreach ($pendingBidUpdates as $upd) {
                        DB::table('ebay2_campaign_ads')
                            ->where('listing_id', $upd['listing_id'])
                            ->update($upd['update']);
                        $bidCount++;
                    }
                });
                $pendingBidUpdates = [];
            };

            foreach ($chunks as $chunk) {
                try {
                    $resp = Http::withToken($token)
                        ->withHeaders([
                            'X-EBAY-C-MARKETPLACE-ID' => 'EBAY-US',
                            'Content-Type' => 'application/json',
                        ])
                        ->post('https://api.ebay.com/sell/recommendation/v1/find?filter=recommendationTypes:{AD}&limit=20',
                            ['listingIds' => $chunk]);

                    $recommendations = $resp->json()['listingRecommendations'] ?? [];

                    foreach ($recommendations as $rec) {
                        $lid = $rec['listingId'] ?? null;
                        $promoteStatus = $rec['marketing']['ad']['promoteWithAd'] ?? null;
                        $bidPercs = $rec['marketing']['ad']['bidPercentages'] ?? [];
                        $suggestedBid = EbayBidPercentage::maximumSuggested($bidPercs);

                        if ($lid) {
                            $update = ['updated_at' => now()];
                            if ($suggestedBid !== null) {
                                $update['suggested_bid'] = $suggestedBid;
                            }
                            if ($promoteStatus) {
                                $update['promote_with_ad'] = $promoteStatus;
                            }

                            if (count($update) > 1) {
                                $pendingBidUpdates[] = [
                                    'listing_id' => (string) $lid,
                                    'update' => $update,
                                ];
                                if (count($pendingBidUpdates) >= $dbChunkSize) {
                                    $flushBids();
                                }
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $this->warn('  ⚠ Recommendation batch error: '.$e->getMessage());
                }

                usleep(200000); // 0.2 seconds — rate-limit friendly
            }

            $flushBids();

            $this->info("✅ Suggested bids / promote status updated: {$bidCount} listings");
        }

        // ── Step 4: Backfill promote_with_ad for any in-campaign row missing it ──
        // The Recommendation API doesn't always return promoteWithAd for in-campaign
        // listings. But "in a campaign" by definition means an ad already exists, so
        // default these to AD_ALREADY_CREATED (matches the eBay 1 data shape).
        if (!$dryRun) {
            $backfilled = DB::table('ebay2_campaign_ads')
                ->whereNotNull('campaign_id')
                ->where(function ($q) {
                    $q->whereNull('promote_with_ad')->orWhere('promote_with_ad', '');
                })
                ->update(['promote_with_ad' => 'AD_ALREADY_CREATED', 'updated_at' => now()]);
            if ($backfilled > 0) {
                $this->info("✅ Backfilled promote_with_ad=AD_ALREADY_CREATED on {$backfilled} in-campaign rows.");
            }
        }

        $this->line('');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        if ($dryRun) {
            $this->info('DRY RUN complete — no data written.');
        } else {
            $this->info("✅ Inserted: {$inserted} | Updated: {$updated} | Errors: {$skipped}");
        }
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        if (! $dryRun) {
            $this->verifyPmtBids();
        }

        return 0;
    }

    /** After an honest C Bid pull, push the Ads Rule PMT bid again where live still differs. */
    private function verifyPmtBids(): void
    {
        $this->line('');
        $this->info('Ads Rule PMT verify — push listings whose live C Bid still differs.');
        $result = app(EbayPmtPushService::class)->applyPmtChanged('ebay2', true);
        if (! empty($result['error'])) {
            $this->warn('Ads Rule PMT verify: '.$result['error']);

            return;
        }
        $this->info(sprintf(
            'Ads Rule PMT verify: pushed %d, unchanged %d, failed %d, skipped %d',
            (int) ($result['success'] ?? 0),
            (int) ($result['unchanged'] ?? 0),
            (int) ($result['failed'] ?? 0),
            (int) ($result['skipped'] ?? 0)
        ));
    }

    /**
     * Insert Eligible / recommended listings that exist in ebay_2_metrics but
     * are still missing from ebay2_campaign_ads.
     */
    private function insertEligibleFromLocalMetrics(string $token): int
    {
        $existingLookup = array_fill_keys(
            DB::table('ebay2_campaign_ads')->pluck('listing_id')->map(fn ($id) => (string) $id)->all(),
            true
        );

        $metrics = DB::table('ebay_2_metrics')
            ->whereNotNull('item_id')
            ->where('item_id', '!=', '')
            ->whereRaw("UPPER(TRIM(COALESCE(listing_status, ''))) = 'ACTIVE'")
            ->select('item_id', 'sku', 'ebay_price')
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($m) => (string) $m->item_id)
            ->map(function ($rows) {
                return $rows->first(fn ($r) => stripos((string) $r->sku, 'PARENT') === 0) ?? $rows->first();
            })
            ->filter(fn ($m) => ! isset($existingLookup[(string) $m->item_id]))
            ->values();

        if ($metrics->isEmpty()) {
            return 0;
        }

        $this->info('🔍 ebay_2_metrics fallback: '.$metrics->count().' ACTIVE listing(s) missing from campaign ads.');

        $inserted = 0;
        foreach ($metrics->chunk(20) as $chunk) {
            $ids = $chunk->pluck('item_id')->map(fn ($id) => (string) $id)->values()->all();
            try {
                $resp = Http::withToken($token)
                    ->withHeaders([
                        'X-EBAY-C-MARKETPLACE-ID' => 'EBAY-US',
                        'Content-Type' => 'application/json',
                    ])
                    ->post('https://api.ebay.com/sell/recommendation/v1/find?filter=recommendationTypes:{AD}&limit=20',
                        ['listingIds' => $ids]);

                foreach ($resp->json()['listingRecommendations'] ?? [] as $rec) {
                    $lid = (string) ($rec['listingId'] ?? '');
                    if ($lid === '') {
                        continue;
                    }
                    $promoteStatus = $rec['marketing']['ad']['promoteWithAd'] ?? null;
                    $bidPercs = $rec['marketing']['ad']['bidPercentages'] ?? [];
                    $suggestedBid = EbayBidPercentage::maximumSuggested($bidPercs);
                    $metric = $chunk->first(fn ($m) => (string) $m->item_id === $lid);
                    DB::table('ebay2_campaign_ads')->updateOrInsert(
                        ['listing_id' => $lid, 'campaign_id' => null],
                        [
                            'campaign_name' => null,
                            'funding_strategy' => null,
                            'campaign_status' => null,
                            'ad_id' => null,
                            'sku' => $metric->sku ?? null,
                            'bid_percentage' => null,
                            'suggested_bid' => $suggestedBid,
                            'price' => $metric->ebay_price ?? null,
                            'promote_with_ad' => $promoteStatus,
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                    $inserted++;
                    $this->line("  → listing_id={$lid} | sku=".($metric->sku ?? '')." | promote={$promoteStatus} | es_bid={$suggestedBid}%");
                }
            } catch (\Exception $e) {
                $this->warn('  ⚠ ebay_2_metrics eligible fetch error: '.$e->getMessage());
            }
            usleep(200000);
        }

        return $inserted;
    }

    /** False when the campaign list was not fetched completely this run (stale-row retirement then stays off). */
    private bool $campaignsOk = true;

    /** False when the ads of the campaign fetched last were not fetched completely. */
    private bool $adsFetchOk = true;

    private function fetchAllCampaigns(string $token): array
    {
        $all    = [];
        $offset = 0;
        $limit  = 200;
        $this->campaignsOk = true;

        do {
            $resp  = Http::withToken($token)
                ->get('https://api.ebay.com/sell/marketing/v1/ad_campaign', [
                    'limit'  => $limit,
                    'offset' => $offset,
                ]);
            if (! $resp->successful()) {
                $this->campaignsOk = false;
                break;
            }
            $data  = $resp->json();
            $batch = $data['campaigns'] ?? [];
            $total = (int)($data['total'] ?? 0);
            $all   = array_merge($all, $batch);
            $offset += $limit;
        } while (count($all) < $total && !empty($batch));

        return $all;
    }

    private function fetchAllAds(string $token, string $campaignId): array
    {
        $all    = [];
        $offset = 0;
        $limit  = 200;
        $this->adsFetchOk = true;

        do {
            $resp  = Http::withToken($token)
                ->get("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/ad", [
                    'limit'  => $limit,
                    'offset' => $offset,
                ]);
            if (! $resp->successful()) {
                $this->adsFetchOk = false;
                break;
            }
            $data  = $resp->json();
            $batch = $data['ads'] ?? [];
            $total = (int)($data['total'] ?? 0);
            $all   = array_merge($all, $batch);
            $offset += $limit;
        } while (count($all) < $total && !empty($batch));

        return $all;
    }

    /**
     * Get eBay 2 access token using EBAY2_* refresh_token credentials.
     * Cached separately from eBay 1 token under `ebay2_access_token`.
     */
    private function getToken(): ?string
    {
        if (Cache::has('ebay2_access_token')) {
            return Cache::get('ebay2_access_token');
        }

        $clientId     = config('services.ebay2.app_id');
        $clientSecret = config('services.ebay2.cert_id');
        $refreshToken = config('services.ebay2.refresh_token');

        if (!$clientId || !$clientSecret || !$refreshToken) {
            $this->error('Missing eBay 2 credentials in config/services.php (EBAY2_APP_ID / EBAY2_CERT_ID / EBAY2_REFRESH_TOKEN).');
            return null;
        }

        // IMPORTANT: Do NOT send a `scope` parameter on refresh.
        // When `scope` is included, eBay returns a token with reduced privileges
        // and the Recommendation API replies 403 ("Insufficient permissions").
        // Omitting `scope` makes the new access token inherit ALL scopes that
        // were granted to the refresh_token at consent time — which is what
        // the Recommendation + Marketing APIs both need.
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => 'https://api.ebay.com/identity/v1/oauth2/token',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'    => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: Basic ' . base64_encode("{$clientId}:{$clientSecret}"),
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            $this->error("eBay 2 token endpoint returned HTTP {$httpCode}: " . substr((string)$response, 0, 300));
            return null;
        }

        $data = json_decode((string)$response, true);
        if (!isset($data['access_token'])) {
            $this->error('eBay 2 token endpoint did not return access_token: ' . substr((string)$response, 0, 300));
            return null;
        }

        Cache::put('ebay2_access_token', $data['access_token'], ($data['expires_in'] ?? 7200) - 60);
        return $data['access_token'];
    }
}
