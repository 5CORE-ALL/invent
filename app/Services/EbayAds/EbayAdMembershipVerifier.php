<?php

namespace App\Services\EbayAds;

/**
 * Asks eBay (read-only) whether a campaign really holds an ad for a listing.
 *
 * A database row saying "listing X is in campaign C" proves nothing about eBay, so the reconciler never moves a
 * campaign row to another listing id until this answers, for both the old and the new listing.
 */
interface EbayAdMembershipVerifier
{
    /**
     * true / false, or null when eBay could not be asked or its answer cannot be trusted (the caller then changes nothing).
     *
     * @param  bool  $liveOnly  true = only an ad that is actually ACTIVE / PAUSED counts (use it to confirm an ad on the NEW
     *                          listing: an archived or ended ad must never be taken as membership). false = any ad that
     *                          eBay still lists counts as present (use it for the OLD listing: when in doubt, keep the row).
     */
    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool;
}
