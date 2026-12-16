<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * GET /sell/marketing/v1/ad_campaign/{id}/ad?listing_ids=... (and GET .../ad_campaign/{id}): read-only, the same calls
 * the ad switch command uses.
 *
 * "Reliable live confirmation" rules:
 *  - answers are remembered inside this object (one run). The ONLY thing remembered across runs is "this ad is live"
 *    (a few hours, see LIVE_TTL): it saves re-asking about the same live ad every hour, and a stale "live" can only make
 *    the reconciler do LESS (keep the row), never more. A "no ad" / "archived" answer is never cached across runs;
 *  - transient failures (network, 429, 5xx) are retried with backoff; anything still failing is null, never "absent";
 *  - a 4xx other than 429 (unknown campaign, bad token, ...) is null, never "absent";
 *  - a body without an `ads` array is null;
 *  - an ad counts as present for the NEW listing only when eBay says its adStatus is ACTIVE or PAUSED. A missing or
 *    unrecognised adStatus is null (unknown), so a changed API shape can never create a campaign membership by accident;
 *  - an ad counts as gone for the OLD listing only when eBay lists no ad, or every ad is ARCHIVED / ENDED / DELETED.
 */
final class EbayApiAdMembershipVerifier implements EbayAdMembershipVerifier
{
    /** How long a confirmed LIVE ad is remembered across runs. */
    public const LIVE_TTL = 6 * 3600;

    private const LIVE = ['ACTIVE', 'PAUSED'];
    private const DEAD = ['ARCHIVED', 'ENDED', 'DELETED'];

    /** @var callable():string */
    private $tokenProvider;

    /** @var array<string, list<array<string, mixed>>|null> */
    private array $adsMemo = [];

    /** @var array<string, string|null> */
    private array $campaignMemo = [];

    /** @var callable(string): array{state: string}|null */
    private $itemState;

    /** @var array<string, string|null> */
    private array $listingMemo = [];

    /**
     * @param  callable():string  $tokenProvider
     * @param  callable(string): array{state: string}|null  $itemState  read-only GetItem lookup (ListingManagerEbayTradingPublisher::itemState)
     */
    public function __construct(callable $tokenProvider, private readonly int $attempts = 3, private readonly int $backoffMicros = 400000, private readonly string $cacheScope = 'default', ?callable $itemState = null)
    {
        $this->tokenProvider = $tokenProvider;
        $this->itemState = $itemState;
    }

    /** How long "this listing is gone" is remembered: an ended / deleted eBay item id never becomes live again. */
    public const GONE_TTL = 7 * 86400;

    public function listingState(string $listingId): ?string
    {
        $listingId = trim($listingId);
        if ($listingId === '' || $this->itemState === null) {
            return null;
        }
        if (array_key_exists($listingId, $this->listingMemo)) {
            return $this->listingMemo[$listingId];
        }
        $goneKey = 'ebay-listing-gone:'.$this->cacheScope.':'.$listingId;
        if (Cache::has($goneKey)) {
            return $this->listingMemo[$listingId] = self::LISTING_GONE;
        }

        try {
            $state = (string) (($this->itemState)($listingId)['state'] ?? 'error');
        } catch (\Throwable) {
            return null; // not memoized: may succeed later in the run
        }
        $result = match ($state) {
            'live', 'sku_absent' => self::LISTING_LIVE,
            'not_found', 'ended', 'foreign' => self::LISTING_GONE,
            default => null,
        };
        if ($result === self::LISTING_GONE) {
            Cache::put($goneKey, 1, self::GONE_TTL);
        }

        return $this->listingMemo[$listingId] = $result;
    }

    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        $ads = $this->ads($campaignId, $listingId);
        if ($ads === null) {
            return null;
        }

        return $liveOnly ? $this->anyLive($ads) : count($ads) > 0;
    }

    public function adState(string $campaignId, string $listingId): ?string
    {
        $cacheKey = $this->liveKey($campaignId, $listingId);
        if (Cache::has($cacheKey)) {
            return self::STATE_LIVE;
        }

        $ads = $this->ads($campaignId, $listingId);
        if ($ads === null) {
            return null;
        }
        if ($ads === []) {
            return self::STATE_NONE;
        }

        $allDead = true;
        foreach ($ads as $ad) {
            $status = strtoupper(trim((string) ($ad['adStatus'] ?? '')));
            if (in_array($status, self::LIVE, true)) {
                Cache::put($cacheKey, 1, self::LIVE_TTL);

                return self::STATE_LIVE;
            }
            if (! in_array($status, self::DEAD, true)) {
                $allDead = false; // no status, or one this code does not know: never call it dead
            }
        }

        return $allDead ? self::STATE_ARCHIVED : null;
    }

    public function campaignStatus(string $campaignId): ?string
    {
        if (array_key_exists($campaignId, $this->campaignMemo)) {
            return $this->campaignMemo[$campaignId];
        }
        $resp = $this->get("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}", []);
        $status = $resp !== null ? strtoupper(trim((string) $resp->json('campaignStatus'))) : '';

        return $this->campaignMemo[$campaignId] = $status !== '' ? $status : null;
    }

    private function liveKey(string $campaignId, string $listingId): string
    {
        return 'ebay-ad-live:'.$this->cacheScope.':'.$campaignId.':'.$listingId;
    }

    /** @return list<array<string, mixed>>|null null = could not be asked / not trustworthy */
    private function ads(string $campaignId, string $listingId): ?array
    {
        $key = $campaignId.'|'.$listingId;
        if (array_key_exists($key, $this->adsMemo)) {
            return $this->adsMemo[$key];
        }
        $resp = $this->get("https://api.ebay.com/sell/marketing/v1/ad_campaign/{$campaignId}/ad", ['listing_ids' => $listingId]);
        $ads = $resp?->json('ads');

        return $this->adsMemo[$key] = is_array($ads) ? array_values($ads) : null;
    }

    /** @param  array<string, mixed>  $query */
    private function get(string $url, array $query): ?\Illuminate\Http\Client\Response
    {
        try {
            $token = ($this->tokenProvider)();
        } catch (\Throwable) {
            return null;
        }

        for ($try = 1; $try <= $this->attempts; $try++) {
            try {
                $resp = Http::withToken($token)->timeout(60)->get($url, $query);
            } catch (\Throwable) {
                $resp = null;
            }

            if ($resp !== null && $resp->successful()) {
                return $resp;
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
            if (in_array($status, self::LIVE, true)) {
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
