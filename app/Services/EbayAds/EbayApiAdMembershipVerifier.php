<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Facades\Http;

/**
 * GET /sell/marketing/v1/ad_campaign/{id}/ad?listing_ids=... : read-only, the same call the ad switch command uses.
 *
 * "Reliable live confirmation" rules:
 *  - answers are remembered only inside this object (one run), never across runs: a cached "no ad yet" could outlive an
 *    enrollment, a cached "ad exists" could outlive a removal;
 *  - transient failures (network, 429, 5xx) are retried with backoff; anything still failing is null, never "absent";
 *  - a 4xx other than 429 (unknown campaign, bad token, ...) is null, never "absent";
 *  - a body without an `ads` array is null;
 *  - liveOnly (the NEW listing): an ad counts only when eBay says its adStatus is ACTIVE or PAUSED. A missing or
 *    unrecognised adStatus is null (unknown), so a changed API shape can never create a campaign membership by accident.
 */
final class EbayApiAdMembershipVerifier implements EbayAdMembershipVerifier
{
    /** @var callable():string */
    private $tokenProvider;

    /** @var array<string, bool|null> */
    private array $memo = [];

    /** @param  callable():string  $tokenProvider */
    public function __construct(callable $tokenProvider, private readonly int $attempts = 3, private readonly int $backoffMicros = 400000)
    {
        $this->tokenProvider = $tokenProvider;
    }

    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        $key = $campaignId.'|'.$listingId.'|'.($liveOnly ? 'live' : 'any');
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = $this->ask($campaignId, $listingId, $liveOnly);
    }

    private function ask(string $campaignId, string $listingId, bool $liveOnly): ?bool
    {
        try {
            $token = ($this->tokenProvider)();
        } catch (\Throwable) {
            return null;
        }

        for ($try = 1; $try <= $this->attempts; $try++) {
            try {
                $resp = Http::withToken($token)->timeout(60)
                    ->get("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/ad", ['listing_ids' => $listingId]);
            } catch (\Throwable) {
                $resp = null;
            }

            if ($resp !== null && $resp->successful()) {
                $ads = $resp->json('ads');
                if (! is_array($ads)) {
                    return null;
                }

                return $liveOnly ? $this->anyLive($ads) : count($ads) > 0;
            }

            if ($resp !== null && $resp->status() >= 400 && $resp->status() < 500 && $resp->status() !== 429) {
                return null;
            }
            if ($try < $this->attempts) {
                usleep($try * $this->backoffMicros);
            }
        }

        return null;
    }

    /** @param  list<array<string, mixed>>  $ads */
    private function anyLive(array $ads): ?bool
    {
        $unknown = false;
        foreach ($ads as $ad) {
            $status = strtoupper(trim((string) ($ad['adStatus'] ?? '')));
            if (in_array($status, ['ACTIVE', 'PAUSED'], true)) {
                return true;
            }
            if ($status === '') {
                $unknown = true;
            }
        }

        // Ads exist but none is provably live: unknown if any lacks a status, else (all ARCHIVED / ENDED / ...) not live.
        return $unknown ? null : false;
    }
}
