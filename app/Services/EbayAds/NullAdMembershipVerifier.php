<?php

namespace App\Services\EbayAds;

/** Never talks to eBay: every campaign row that needs a membership check stays "unverified" and untouched. */
final class NullAdMembershipVerifier implements EbayAdMembershipVerifier
{
    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        return null;
    }

    public function adState(string $campaignId, string $listingId): ?string
    {
        return null;
    }

    public function campaignStatus(string $campaignId): ?string
    {
        return null;
    }

    public function listingState(string $listingId): ?string
    {
        return null;
    }
}
