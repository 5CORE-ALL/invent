<?php

namespace App\Support\Marketplace;

use Illuminate\Support\Facades\DB;

/**
 * Which ads the campaign-ads sync should mirror into the *_campaign_ads tables.
 *
 * eBay keeps an ad as ARCHIVED after the ad was removed or its listing ended, and the campaign's ad list still returns it.
 * Mirroring such an ad on a listing that is not live gives a "campaign" row for something that no longer exists: it stays
 * RUNNING / PAUSED for ever, is counted as a running ad, and comes back every day after the reconciler retires it. That
 * was the root cause of the ghost rows that kept re-appearing.
 *
 * Only an ARCHIVED ad on a listing that is NOT live is skipped. An ad on a live listing is always mirrored as before.
 */
final class EbayCampaignAdMirrorRules
{
    /** @param  array<string, mixed>  $ad  one entry of GET /ad_campaign/{id}/ad */
    public static function skipsMirror(array $ad, bool $listingIsLive): bool
    {
        return ! $listingIsLive && strtoupper(trim((string) ($ad['adStatus'] ?? ''))) === 'ARCHIVED';
    }

    /**
     * item id => true for every listing of a metrics table that is not ended / not listed.
     *
     * @return array<string, true>
     */
    public static function liveItems(string $metricsTable): array
    {
        $live = [];
        foreach (DB::table($metricsTable)->whereNotNull('item_id')->get(['item_id', 'listing_status']) as $m) {
            if (! EbayListingEnded::isEnded($m->listing_status) && ! EbayListingEnded::isNotListed($m->listing_status)) {
                $live[trim((string) $m->item_id)] = true;
            }
        }

        return $live;
    }
}
