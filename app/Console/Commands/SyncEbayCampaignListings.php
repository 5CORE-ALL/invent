<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ProcessesUpdatesInChunks;
use App\Models\EbayMetric;
use App\Services\EbayPmtPushService;
use App\Services\EbayApiService;
use App\Support\EbayCampaignAdLiveBid;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

/**
 * Fetches ALL eBay campaign ads directly from eBay Marketing API
 * and inserts every listing into ebay_campaign_ads (inventory_db).
 *
 * NO product_master matching — just raw insert of all ad listings.
 * Runs daily at 20:30 IST. eBay 1 S Bid Autopush runs when a slab or 0-sold value changes.
 */
class SyncEbayCampaignListings extends Command
{
    use ProcessesUpdatesInChunks;

    protected $signature   = 'ebay:sync-campaign-listings {--dry-run : Show what would be inserted without writing} {--eligible-only : Skip campaign fetch and only sync eligible (non-campaign) listings} {--bids-only : Skip campaign fetch and eligible sync; only refresh suggested_bid (ES bid) for existing listings} {--chunk= : Override DB write chunk size (default from cron-monitor config)}';
    protected $description = 'Sync ALL eBay campaign ad listings into inventory_db.ebay_campaign_ads (no product_master filter)';

    public function handle()
    {
        $dryRun = $this->option('dry-run');
        $eligibleOnly = $this->option('eligible-only');
        $bidsOnly = $this->option('bids-only');

        if ($dryRun) {
            $this->warn('=== DRY RUN — nothing written ===');
        }
        if ($eligibleOnly) {
            $this->warn('=== ELIGIBLE-ONLY — skipping campaign fetch (Step 1) and suggested-bid refresh (Step 3) ===');
        }
        if ($bidsOnly) {
            $this->warn('=== BIDS-ONLY — skipping campaign fetch (Step 1) and eligible sync (Step 2); only refreshing suggested bids + promote status (Step 3) ===');
        }

        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info('🔄 eBay Campaign Ads Sync → inventory_db.ebay_campaign_ads');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        $token = $this->getToken();
        if (!$token) {
            $this->error('Failed to get eBay access token.');
            return 1;
        }
        $this->info('✓ Token obtained');

        $inserted = 0;
        $updated  = 0;
        $skipped  = 0;
        $liveCampaignIds = [];
        $seenAds = [];

        // item_id => SKU of every metrics row. Campaign ads come from eBay without a SKU; stamping it here while the
        // listing is live is what lets a later relist be matched to its old ad row (ebay_metrics overwrites item_id on a
        // relist, after which the old id can no longer be tied to its SKU: the cause of the blank-SKU ghost rows).
        $skuByItem = DB::table('ebay_metrics')
            ->whereNotNull('item_id')->where('item_id', '!=', '')
            ->whereNotNull('sku')->where('sku', '!=', '')
            ->pluck('sku', 'item_id')
            ->mapWithKeys(fn ($sku, $item) => [(string) $item => trim((string) $sku)])
            ->all();
        // Listings that are live now: an ARCHIVED ad on any other listing is a dead record, not an ad (see EbayCampaignAdMirrorRules).
        $liveItems = \App\Support\Marketplace\EbayCampaignAdMirrorRules::liveItems('ebay_metrics');
        $archivedSkipped = 0;

        // ── Step 1: Fetch ALL campaigns and their ads (skipped in --eligible-only / --bids-only) ──
        if (!$eligibleOnly && !$bidsOnly) {
        // Fetch ALL campaigns (paginated)
        $this->info('Fetching all campaigns...');
        $campaigns = $this->fetchAllCampaigns($token);
        $this->info('Found ' . count($campaigns) . ' campaigns.');
        $this->line('');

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
                if (\App\Support\Marketplace\EbayCampaignAdMirrorRules::skipsMirror($liveAd, isset($liveItems[(string) ($liveAd['listingId'] ?? '')]))) {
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
            if (! $dryRun) {
                $needSku = [];
                foreach ($ads as $a) {
                    $item = (string) ($a['listingId'] ?? '');
                    if ($item !== '' && ! isset($skuByItem[$item])) {
                        $needSku[] = $item;
                    }
                }
                if ($needSku !== []) {
                    $skuByItem += \App\Services\EbayAds\EbayAdSkuFallback::resolve('ebay1', $needSku);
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
                            $exists = DB::table('ebay_campaign_ads')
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
                                DB::table('ebay_campaign_ads')
                                    ->where('listing_id', $listingId)
                                    ->where('campaign_id', (string) $campaignId)
                                    ->update($row);
                                $upd++;
                            } else {
                                $row['created_at'] = now();
                                DB::table('ebay_campaign_ads')->insert($row);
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
        // Step 1 ran: drop the ad rows eBay no longer has (ads that left a campaign kept status RUNNING forever).
        if (!$dryRun) {
            $retired = \App\Support\Marketplace\EbayCampaignAdsStaleRetire::retire('ebay_campaign_ads', $seenAds, $liveCampaignIds, $this->campaignsOk);
            if ($retired > 0) {
                $this->info("🧹 Retired {$retired} ad row(s) eBay no longer has (deleted, or kept as a no-campaign row when it was the only row of its listing).");
            }
        }
        } // end Step 1 (!$eligibleOnly)

        if (!$dryRun) {
            $remapped = \App\Support\Marketplace\EbayCampaignEndedListingRemap::remapEndedRows('ebay_campaign_ads');
            if ($remapped > 0) {
                $this->info("🔄 Remapped {$remapped} ENDED campaign-ad row(s) to a newer live listing id.");
            }
        }

        // ── Step 2: Fetch eligible non-campaign listings from ebay_metrics ──
        if (!$dryRun && !$bidsOnly) {
            $this->line('');
            $this->info('🔍 Fetching eligible listings not yet in any campaign...');

            // Get all listing_ids already in our table
            $existingIds = DB::table('ebay_campaign_ads')
                ->pluck('listing_id')
                ->map(fn($id) => (string)$id)
                ->toArray();

            // Stream ebay_metrics (chunkById) — API batches stay at 20; DB writes flush at config size.
            $existingLookup = array_fill_keys($existingIds, true);
            $dbChunkSize = $this->monitoredChunkSize();
            $eligibleInserted = 0;
            $pendingDbRows = [];
            $eligibleFound = 0;

            $flushEligible = function () use (&$pendingDbRows, &$eligibleInserted) {
                if ($pendingDbRows === []) {
                    return;
                }
                DB::transaction(function () use (&$pendingDbRows, &$eligibleInserted) {
                    foreach ($pendingDbRows as $row) {
                        DB::table('ebay_campaign_ads')->updateOrInsert(
                            ['listing_id' => $row['listing_id'], 'campaign_id' => null],
                            $row
                        );
                        $eligibleInserted++;
                    }
                });
                $pendingDbRows = [];
            };

            \App\Models\EbayMetric::whereNotNull('item_id')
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

                    // API page size unchanged (20)
                    foreach ($notInCampaign->chunk(20) as $chunk) {
                        $ids = $chunk->pluck('item_id')->map(fn ($id) => (string) $id)->toArray();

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

                                $suggestedBid = \App\Support\EbayBidPercentage::maximumSuggested($bidPercs);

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
            $this->info("Found {$eligibleFound} listings not in any campaign.");
            $this->info("✅ Eligible listings inserted/updated: {$eligibleInserted}");
        }

        // ── Step 3: Refresh suggested_bid + promote_with_ad for all listings ──
        // Step 2 only inserts listings that are not already in the table, so without
        // this refresh a first-sync UNDETERMINED stays forever even after eBay
        // flips the listing to RECOMMENDED (Eligible).
        if (!$dryRun && !$eligibleOnly) {
            $this->line('');
            $this->info('🔍 Fetching suggested bids from Recommendation API (batches of 20)...');

            $allListingIds = DB::table('ebay_campaign_ads')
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
                        DB::table('ebay_campaign_ads')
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
                        $suggestedBid = \App\Support\EbayBidPercentage::maximumSuggested($bidPercs);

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

                usleep(200000); // 0.2 seconds
            }

            $flushBids();
            $this->info("✅ Suggested bids / promote status updated: {$bidCount} listings");
        }

        // ── Step 4: Backfill promote_with_ad for any in-campaign row missing it ──
        if (!$dryRun && !$eligibleOnly) {
            $backfilled = DB::table('ebay_campaign_ads')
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
        $result = app(EbayPmtPushService::class)->applyPmtChanged('ebay1', true);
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

    private function getToken(): ?string
    {
        if (Cache::has('ebay_access_token')) {
            return Cache::get('ebay_access_token');
        }

        $clientId     = config('services.ebay.app_id');
        $clientSecret = config('services.ebay.cert_id');
        $refreshToken = config('services.ebay.refresh_token');

        if (!$clientId || !$clientSecret || !$refreshToken) {
            $this->error('Missing eBay credentials in config/services.php');
            return null;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => 'https://api.ebay.com/identity/v1/oauth2/token',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'    => 'refresh_token',
                'refresh_token' => $refreshToken,
                // sell.marketing → ad_campaign/ad endpoints (Step 1);
                // sell.inventory → Recommendation API findListingRecommendations
                // (Steps 2 & 3). Without sell.inventory those calls return 403.
                'scope'         => 'https://api.ebay.com/oauth/api_scope/sell.marketing https://api.ebay.com/oauth/api_scope/sell.inventory',
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: Basic ' . base64_encode("{$clientId}:{$clientSecret}"),
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) return null;

        $data = json_decode($response, true);
        if (!isset($data['access_token'])) return null;

        Cache::put('ebay_access_token', $data['access_token'], ($data['expires_in'] ?? 7200) - 60);
        return $data['access_token'];
    }
}
