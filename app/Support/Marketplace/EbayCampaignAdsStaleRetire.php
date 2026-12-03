<?php

namespace App\Support\Marketplace;

use Illuminate\Support\Facades\DB;

/**
 * Retire ad rows that eBay no longer has.
 *
 * The campaign-ads sync only ever inserts / updates the ads eBay returns. An ad that left a campaign (listing ended,
 * moved to another campaign, campaign deleted) kept its old row with campaign_status RUNNING forever. Those ghosts were
 * counted as running ads, got bid pushes that eBay answered with "no ad for this listing", showed up as "skipped" and
 * hid the listing's real ad row behind a stale bid.
 *
 * A row is retired only when this run saw eBay's full answer for its campaign (every page ok), so a failed or partial
 * API call can never retire a live ad.
 */
final class EbayCampaignAdsStaleRetire
{
    /** Status given to a row whose ad is gone from eBay. Not RUNNING, so no push or running-ad count picks it up. */
    public const STATUS = 'NOT_IN_CAMPAIGN';

    /** Never retire more than this share of the rows in one run: a share this large means the sync saw bad data. */
    public const MAX_SHARE = 0.5;

    /**
     * @param  array<string, array<string, true>>  $seen  campaign id => listing ids eBay returned, only for campaigns whose ads were fetched completely
     * @param  list<string>  $liveCampaignIds  every campaign id eBay returned in this run
     * @param  bool  $campaignListOk  the campaign list itself was fetched completely
     * @return int rows retired (0 when the safety checks stop the run)
     */
    public static function retire(string $table, array $seen, array $liveCampaignIds, bool $campaignListOk): int
    {
        if (! $campaignListOk || $liveCampaignIds === []) {
            return 0;
        }
        $live = array_fill_keys(array_map('strval', $liveCampaignIds), true);

        $stale = [];
        $total = 0;
        DB::table($table)
            ->whereNotNull('campaign_id')
            ->where('campaign_id', '!=', '')
            ->orderBy('id')
            ->select(['id', 'campaign_id', 'listing_id', 'campaign_status'])
            ->chunkById(2000, function ($rows) use (&$stale, &$total, $live, $seen) {
                foreach ($rows as $row) {
                    $total++;
                    if (strtoupper((string) $row->campaign_status) === self::STATUS) {
                        continue;
                    }
                    $cid = (string) $row->campaign_id;
                    if (! isset($live[$cid])) {
                        $stale[] = $row->id; // the whole campaign is gone
                    } elseif (isset($seen[$cid]) && ! isset($seen[$cid][(string) $row->listing_id])) {
                        $stale[] = $row->id; // campaign fetched completely and this listing is not in it
                    }
                }
            });

        if ($stale === [] || $total === 0 || count($stale) / $total > self::MAX_SHARE) {
            return 0;
        }
        foreach (array_chunk($stale, 500) as $ids) {
            // Query builder update: updated_at stays the last time the ad was seen on eBay.
            DB::table($table)->whereIn('id', $ids)->update(['campaign_status' => self::STATUS]);
        }

        return count($stale);
    }
}
