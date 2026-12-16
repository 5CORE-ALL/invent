<?php

namespace App\Services\EbayAds;

/** Never talks to eBay: every campaign row that needs a membership check stays "unverified" and untouched. */
final class NullAdMembershipVerifier implements EbayAdMembershipVerifier
{
    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        return null;
    }
}
