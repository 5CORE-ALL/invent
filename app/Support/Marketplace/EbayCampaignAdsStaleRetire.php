<?php

namespace App\Support\Marketplace;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retire ad rows that eBay no longer has.
 *
 * The campaign-ads sync only ever inserts / updates the ads eBay returns. An ad that left a campaign (listing ended,
 * moved to another campaign, campaign deleted) kept its old row with campaign_status RUNNING forever. Those ghosts were
 * counted as running ads, got bid pushes that eBay answered with "no ad for this listing", showed up as "skipped",
 * hid the listing's real ad row behind a stale bid and kept the listing off the Missing Ads list.
 *
 * What a retired row becomes:
 *  - the listing still has another row (a live ad, or a no-campaign row): the ghost is deleted;
 *  - it was the listing's only row: it becomes a normal "no campaign" row (campaign fields cleared, same shape the
 *    campaign-ads page inserts for a listing without an ad), so the listing shows up as Missing Ads when it is in stock.
 *
 * A row is retired only when this run saw eBay's full answer for its campaign (every page ok), so a failed or partial
 * API call can never retire a live ad.
 */
final class EbayCampaignAdsStaleRetire
{
    /**
     * Interim status an earlier version gave to a retired row. Rows still carrying it are retired for good on the next
     * run; the push and the grids also ignore it until then.
     */
    public const STATUS = 'NOT_IN_CAMPAIGN';

    /** Never retire more than this share of the rows with a campaign in one run: a share this large means the sync saw bad data. */
    public const MAX_SHARE = 0.5;

    /**
     * @param  array<string, array<string, true>>  $seen  campaign id => listing ids eBay returned, only for campaigns whose ads were fetched completely
     * @param  list<string>  $liveCampaignIds  every campaign id eBay returned in this run
     * @param  bool  $campaignListOk  the campaign list itself was fetched completely
     * @return int ad rows retired (0 when the safety checks stop the run)
     */
    public static function retire(string $table, array $seen, array $liveCampaignIds, bool $campaignListOk): int
    {
        if (! $campaignListOk || $liveCampaignIds === []) {
            return 0;
        }
        $live = array_fill_keys(array_map('strval', $liveCampaignIds), true);

        /** @var array<string, list<int>> $staleByListing  listing id => stale row ids */
        $staleByListing = [];
        /** @var array<string, int> $keptByListing  listing id => rows that stay */
        $keptByListing = [];
        $withCampaign = 0;
        $staleCount = 0;

        DB::table($table)
            ->orderBy('id')
            ->select(['id', 'campaign_id', 'listing_id', 'campaign_status'])
            ->chunkById(2000, function ($rows) use (&$staleByListing, &$keptByListing, &$withCampaign, &$staleCount, $live, $seen) {
                foreach ($rows as $row) {
                    $listing = (string) $row->listing_id;
                    $cid = trim((string) $row->campaign_id);
                    $isStale = false;
                    if ($cid !== '') {
                        $withCampaign++;
                        if (strtoupper((string) $row->campaign_status) === self::STATUS) {
                            $isStale = true; // retired by the earlier version of this class
                        } elseif (! isset($live[$cid])) {
                            $isStale = true; // the whole campaign is gone
                        } elseif (isset($seen[$cid]) && ! isset($seen[$cid][$listing])) {
                            $isStale = true; // campaign fetched completely and this listing is not in it
                        }
                    }
                    if ($isStale) {
                        $staleByListing[$listing][] = (int) $row->id;
                        $staleCount++;
                    } else {
                        $keptByListing[$listing] = ($keptByListing[$listing] ?? 0) + 1;
                    }
                }
            });

        if ($staleCount === 0 || $withCampaign === 0 || $staleCount / $withCampaign > self::MAX_SHARE) {
            return 0;
        }

        $delete = [];
        $convert = [];
        foreach ($staleByListing as $listing => $ids) {
            sort($ids);
            if (($keptByListing[$listing] ?? 0) === 0) {
                $convert[] = array_pop($ids); // newest stale row stays as the listing's no-campaign row
            }
            array_push($delete, ...$ids);
        }

        DB::transaction(function () use ($table, $delete, $convert) {
            // The whole row stays in the reconcile audit trail first, so nothing this sync retires is lost for good.
            self::audit($table, $delete, 'archive_row');
            self::audit($table, $convert, 'clear_campaign');
            foreach (array_chunk($delete, 500) as $ids) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
            foreach (array_chunk($convert, 500) as $ids) {
                // Same shape as the no-campaign rows the campaign-ads page inserts. sku, price and suggested_bid stay.
                DB::table($table)->whereIn('id', $ids)->update([
                    'campaign_id' => null,
                    'campaign_name' => null,
                    'funding_strategy' => null,
                    'campaign_status' => null,
                    'ad_id' => null,
                    'bid_percentage' => null,
                    'promote_with_ad' => 'UNDETERMINED',
                    'updated_at' => now(),
                ]);
            }
        });

        return $staleCount;
    }

    /**
     * @param  list<int>  $ids
     */
    private static function audit(string $table, array $ids, string $action): void
    {
        try {
            if ($ids === [] || ! Schema::hasTable('ebay_ad_reconcile_audit')) {
                return;
            }
            $account = match ($table) {
                'ebay2_campaign_ads' => 'ebay2',
                'ebay3_campaign_ads' => 'ebay3',
                default => 'ebay1',
            };
            foreach (array_chunk($ids, 500) as $chunk) {
                $rows = [];
                foreach (DB::table($table)->whereIn('id', $chunk)->get() as $row) {
                    $rows[] = [
                        'run_id' => null, 'account' => $account, 'action' => $action, 'ads_row_id' => $row->id,
                        'listing_id' => (string) $row->listing_id, 'new_listing_id' => null, 'sku' => $row->sku ?? null,
                        'reason' => 'sync_retired_stale_ad', 'before_row' => json_encode($row), 'created_at' => now(),
                    ];
                }
                DB::table('ebay_ad_reconcile_audit')->insert($rows);
            }
        } catch (\Throwable) {
            // never let bookkeeping break the sync
        }
    }
}
