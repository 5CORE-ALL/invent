<?php

namespace App\Services\EbayAds;

/**
 * Asks eBay (read-only) what state an ad / campaign really is in.
 *
 * A database row saying "listing X is in campaign C" proves nothing about eBay, so the reconciler never moves, retires
 * or re-points a campaign row until this answers.
 */
interface EbayAdMembershipVerifier
{
    /** An ad on the listing that is ACTIVE or PAUSED on eBay. */
    public const STATE_LIVE = 'live';

    /** The listing's ads in that campaign exist but are all ARCHIVED / ENDED / DELETED: no membership any more. */
    public const STATE_ARCHIVED = 'archived';

    /** eBay lists no ad at all for that listing in that campaign. */
    public const STATE_NONE = 'none';

    /** The listing (item id) is an active listing of this store on eBay. */
    public const LISTING_LIVE = 'live';

    /** eBay no longer has the listing as an active listing of this store (ended, deleted, unknown, or another seller's). */
    public const LISTING_GONE = 'gone';

    /**
     * true / false, or null when eBay could not be asked or its answer cannot be trusted (the caller then changes nothing).
     *
     * @param  bool  $liveOnly  true = only an ad that is actually ACTIVE / PAUSED counts (use it to confirm an ad on the NEW
     *                          listing: an archived or ended ad must never be taken as membership). false = any ad that
     *                          eBay still lists counts as present (when in doubt, keep the row).
     */
    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool;

    /**
     * What eBay says about the ad(s) of this listing in this campaign: STATE_LIVE, STATE_ARCHIVED, STATE_NONE, or null
     * when eBay could not be asked / answered with a status this code does not know (never guessed).
     */
    public function adState(string $campaignId, string $listingId): ?string;

    /** The campaign's own status on eBay (RUNNING, PAUSED, ENDED, ...), or null when unknown. */
    public function campaignStatus(string $campaignId): ?string;

    /**
     * Is this item id still an active listing of this store? LISTING_LIVE / LISTING_GONE, or null when eBay could not be
     * asked or answered unclearly (never guessed). Used to CONFIRM that a placeholder row describes nothing real before
     * it is retired.
     */
    public function listingState(string $listingId): ?string;
}
