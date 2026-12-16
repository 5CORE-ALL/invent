<?php

namespace App\Services\EbayAds;

use App\Support\Marketplace\EbayListingEnded;

/**
 * Works out, without writing anything, how the ad rows of one eBay account should follow relisted SKUs.
 *
 * Rules (each one exists to keep live eBay campaigns safe):
 *  - A listing is matched to its relist by the EXACT SKU only, and only when that SKU has exactly ONE live listing.
 *  - A RUNNING campaign row is never changed, moved or deleted. It is flagged for review.
 *  - A row that says "this listing is in campaign C" is only moved to another listing id after eBay itself confirms
 *    the ad is gone from the old listing and present on the new one (a database remap cannot move a campaign member).
 *  - Everything else the planner cannot prove is flagged, not changed.
 *  - Rows that are removed are archived in the audit table with the full row first.
 */
final class EbayAdsReconcilePlanner
{
    /** Campaign statuses that count as "the listing has a campaign". */
    public const LIVE_CAMPAIGN = ['RUNNING', 'PAUSED', 'SYSTEM_PAUSED'];

    /** Campaign statuses that mean the campaign is over (no eBay check needed before treating the row as dead). */
    public const DEAD_CAMPAIGN = ['ENDED', 'INACTIVE', 'NOT_IN_CAMPAIGN'];

    private ReconcilePlan $plan;

    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    /** @var array<string, array<int, true>> listing id => row ids */
    private array $byListing = [];

    /** @var array<string, array{sku: string, status: string, live: bool}> */
    private array $metricByItem = [];

    /** @var array<string, array<string, true>> normalized sku => live item ids */
    private array $liveBySku = [];

    /** @var array<string, array<string, string>> item id => [normalized sku => sku] */
    private array $histByItem = [];

    /** @var array<string, array<string, true>> normalized sku => item ids ever seen with that sku */
    private array $histBySku = [];

    /** @var array<string, true> */
    private array $knownSkus = [];

    /** @var array<string, list<array<string, mixed>>> normalized sku => old listings the plan moved / archived rows of */
    private array $relistHints = [];

    private int $verifications = 0;

    public function __construct(
        private readonly EbayAdMembershipVerifier $verifier,
        private readonly int $maxVerifications = 150,
    ) {}

    /**
     * @param  iterable<object|array>  $ads  every row of the account's campaign-ads table
     * @param  iterable<object|array>  $metrics  item_id, sku, listing_status of the account's metrics table
     * @param  iterable<object|array>  $history  item_id, sku rows of ebay_listing_id_history
     * @param  callable(list<string>):array<string, list<string>>  $skuLookup  item id => SKUs found in order history & co
     * @param  array{row_ids: array<int,true>, listing_ids: array<string,true>, skus: array<string,true>}|null  $scope  null = everything
     */
    public function plan(iterable $ads, iterable $metrics, iterable $history, callable $skuLookup, ?array $scope = null): ReconcilePlan
    {
        $this->reset();
        $this->index($ads, $metrics, $history);

        $this->phaseSkus($skuLookup, $scope);
        $this->phaseRedundantPlaceholders($scope);
        $this->phaseStaleRows($scope);
        $this->phaseNewListings($scope);

        $this->plan->stats['verifications'] = $this->verifications;

        return $this->plan;
    }

    // ───────────────────────── indexing ─────────────────────────

    private function reset(): void
    {
        $this->plan = new ReconcilePlan();
        $this->rows = $this->byListing = $this->metricByItem = $this->liveBySku = [];
        $this->histByItem = $this->histBySku = $this->knownSkus = $this->relistHints = [];
        $this->verifications = 0;
    }

    private function index(iterable $ads, iterable $metrics, iterable $history): void
    {
        foreach ($ads as $r) {
            $a = (array) $r;
            $id = (int) $a['id'];
            $this->rows[$id] = $a;
            $this->byListing[trim((string) ($a['listing_id'] ?? ''))][$id] = true;
        }
        ksort($this->rows);

        foreach ($metrics as $m) {
            $m = (array) $m;
            $item = trim((string) ($m['item_id'] ?? ''));
            if ($item === '') {
                continue;
            }
            $sku = trim((string) ($m['sku'] ?? ''));
            $status = (string) ($m['listing_status'] ?? '');
            $live = ! EbayListingEnded::isEnded($status) && ! EbayListingEnded::isNotListed($status);
            $this->metricByItem[$item] = ['sku' => $sku, 'status' => strtoupper(trim($status)), 'live' => $live];
            if ($live) {
                $this->plan->liveListingIds[$item] = true;
            }
            if ($sku !== '') {
                $n = EbayAdsAccount::normSku($sku);
                $this->knownSkus[$n] = true;
                if ($live) {
                    $this->liveBySku[$n][$item] = true;
                }
            }
        }

        foreach ($history as $h) {
            $h = (array) $h;
            $item = trim((string) ($h['item_id'] ?? ''));
            $sku = trim((string) ($h['sku'] ?? ''));
            if ($item === '' || $sku === '') {
                continue;
            }
            $n = EbayAdsAccount::normSku($sku);
            $this->histByItem[$item][$n] = $sku;
            $this->histBySku[$n][$item] = true;
            $this->knownSkus[$n] = true;
        }
    }

    private function inScope(array $row, ?array $scope): bool
    {
        if ($scope === null) {
            return true;
        }

        return isset($scope['row_ids'][(int) $row['id']])
            || isset($scope['listing_ids'][trim((string) ($row['listing_id'] ?? ''))])
            || (trim((string) ($row['sku'] ?? '')) !== '' && isset($scope['skus'][EbayAdsAccount::normSku($row['sku'])]));
    }

    private function listingInScope(string $item, string $sku, ?array $scope): bool
    {
        return $scope === null || isset($scope['listing_ids'][$item]) || ($sku !== '' && isset($scope['skus'][EbayAdsAccount::normSku($sku)]));
    }

    private function isLive(string $listingId): bool
    {
        return $this->metricByItem[$listingId]['live'] ?? false;
    }

    private static function status(array $row): string
    {
        return strtoupper(trim((string) ($row['campaign_status'] ?? '')));
    }

    private static function hasCampaign(array $row): bool
    {
        return trim((string) ($row['campaign_id'] ?? '')) !== '';
    }

    /**
     * A "no campaign" placeholder: no campaign id AND no live-looking status. A row that says RUNNING / PAUSED without a
     * campaign id is inconsistent data: it is never treated as a placeholder, so it is never archived or remapped.
     */
    private static function isPlaceholder(array $row): bool
    {
        return ! self::hasCampaign($row) && ! in_array(self::status($row), self::LIVE_CAMPAIGN, true);
    }

    /** A campaign row that really is an ad on the listing: RUNNING / PAUSED / SYSTEM_PAUSED. */
    private static function isLiveCampaignRow(array $row): bool
    {
        return self::hasCampaign($row) && in_array(self::status($row), self::LIVE_CAMPAIGN, true);
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $listingId): array
    {
        $out = [];
        foreach (array_keys($this->byListing[$listingId] ?? []) as $id) {
            $out[] = $this->rows[$id];
        }

        return $out;
    }

    private function hasLiveCampaign(string $listingId): bool
    {
        foreach ($this->rowsOf($listingId) as $r) {
            if (self::isLiveCampaignRow($r)) {
                return true;
            }
        }

        return false;
    }

    // ───────────────────────── phase 1: missing SKUs ─────────────────────────

    private function phaseSkus(callable $skuLookup, ?array $scope): void
    {
        $blank = [];
        foreach ($this->rows as $id => $row) {
            if (trim((string) ($row['sku'] ?? '')) === '' && $this->inScope($row, $scope)) {
                $blank[$id] = trim((string) $row['listing_id']);
            }
        }
        if ($blank === []) {
            return;
        }

        // Siblings: another row of the same listing that already has a SKU.
        $sibling = [];
        foreach ($this->rows as $row) {
            $s = trim((string) ($row['sku'] ?? ''));
            if ($s !== '') {
                $sibling[trim((string) $row['listing_id'])] ??= $s;
            }
        }

        $resolved = [];  // id => [sku, source]
        $ambiguous = []; // id => true
        $needLookup = [];
        foreach ($blank as $id => $item) {
            $fromMetric = $this->metricByItem[$item]['sku'] ?? '';
            if ($fromMetric !== '') {
                $resolved[$id] = [$fromMetric, 'metrics'];
            } elseif (isset($this->histByItem[$item])) {
                if (count($this->histByItem[$item]) === 1) {
                    $resolved[$id] = [reset($this->histByItem[$item]), 'id_history'];
                } else {
                    $ambiguous[$id] = true;
                }
            } elseif (isset($sibling[$item])) {
                $resolved[$id] = [$sibling[$item], 'sibling_row'];
            } else {
                $needLookup[$item] = true;
            }
        }

        $found = $needLookup === [] ? [] : $skuLookup(array_keys($needLookup));
        foreach ($blank as $id => $item) {
            if (isset($resolved[$id]) || isset($ambiguous[$id])) {
                continue;
            }
            $skus = array_values(array_unique(array_map('trim', $found[$item] ?? [])));
            if (count($skus) === 1 && $skus[0] !== '') {
                $resolved[$id] = [$skus[0], 'order_history'];
                continue;
            }
            if (count($skus) > 1) {
                $ambiguous[$id] = true;
                continue;
            }
            // "PARENT X" campaign: X counts only when it is a SKU we know (never trust a free-text name blindly).
            $name = trim((string) preg_replace('/\s+KW$/i', '', trim((string) ($this->rows[$id]['campaign_name'] ?? ''))));
            if (stripos($name, 'PARENT ') === 0 && isset($this->knownSkus[EbayAdsAccount::normSku($name)])) {
                $resolved[$id] = [$name, 'parent_campaign_name'];
            }
        }

        foreach ($blank as $id => $item) {
            $row = $this->rows[$id];
            $this->plan->evaluatedRowIds[$id] = true;
            if (isset($resolved[$id])) {
                [$sku, $source] = $resolved[$id];
                $this->rows[$id]['sku'] = $sku;
                $this->plan->actions[] = ['kind' => 'sku_fill', 'row_id' => $id, 'listing_id' => $item, 'sku' => $sku, 'reason' => $source];
                $this->plan->bump('sku_filled');
                $this->plan->bump('sku_filled_'.$source);
                continue;
            }
            $this->plan->flag([
                'type' => ReconcilePlan::FLAG_MISSING_SKU,
                'reason' => isset($ambiguous[$id]) ? 'ambiguous_sku' : 'no_sku_source',
                'listing_id' => $item,
                'new_listing_id' => null,
                'sku' => null,
                'campaign_id' => $row['campaign_id'] ?? null,
                'campaign_name' => $row['campaign_name'] ?? null,
                'ads_row_id' => $id,
                'details' => ['campaign_status' => self::status($row), 'listing_in_metrics' => isset($this->metricByItem[$item])],
            ]);
        }
    }

    // ───────────────────────── phase 2: duplicate / redundant no-campaign rows ─────────────────────────

    private function phaseRedundantPlaceholders(?array $scope): void
    {
        foreach ($this->byListing as $item => $ids) {
            if ($item === '' || ! $this->isLive($item) || (count($ids) < 2 && ! $this->hasLiveCampaign($item))) {
                continue;
            }
            $placeholders = [];
            foreach (array_keys($ids) as $id) {
                $row = $this->rows[$id];
                if (self::isPlaceholder($row) && $this->inScope($row, $scope)) {
                    $placeholders[] = $row;
                }
            }
            if ($placeholders === []) {
                continue;
            }

            if ($this->hasLiveCampaign($item)) {
                // The listing has a real ad: a "no campaign" placeholder beside it only misleads.
                foreach ($placeholders as $p) {
                    $this->archive($p, 'redundant_placeholder_listing_has_campaign', $item);
                }
                continue;
            }
            if (count($placeholders) > 1) {
                usort($placeholders, fn ($a, $b) => $this->placeholderRank($b) <=> $this->placeholderRank($a) ?: (int) $b['id'] <=> (int) $a['id']);
                array_shift($placeholders); // keep the best one
                foreach ($placeholders as $p) {
                    $this->plan->bump('duplicate_no_campaign');
                    $this->archive($p, 'duplicate_no_campaign_row', $item);
                }
            }
        }
    }

    private function placeholderRank(array $row): int
    {
        $promote = strtoupper(trim((string) ($row['promote_with_ad'] ?? '')));

        return (in_array($promote, ['', 'UNDETERMINED'], true) ? 0 : 2) + ($row['suggested_bid'] ?? null ? 1 : 0);
    }

    // ───────────────────────── phase 3: rows of listings that are not live any more ─────────────────────────

    private function phaseStaleRows(?array $scope): void
    {
        foreach (array_keys($this->rows) as $id) {
            if (! isset($this->rows[$id])) {
                continue; // archived earlier in this pass
            }
            $row = $this->rows[$id];
            $lid = trim((string) $row['listing_id']);
            if ($this->isLive($lid) || ! $this->inScope($row, $scope)) {
                continue;
            }
            $this->plan->evaluatedRowIds[$id] = true;
            $this->plan->bump('stale_rows');

            $sku = trim((string) ($row['sku'] ?? ''));
            $status = self::status($row);
            $running = $status === 'RUNNING'; // RUNNING counts even if campaign_id is blank: never touched

            if ($sku === '') {
                // Already queued as MISSING_SKU in phase 1; a RUNNING one is also an old running campaign.
                if ($running) {
                    $this->flagStale($row, ReconcilePlan::FLAG_OLD_RUNNING, 'no_sku', null);
                }

                continue;
            }

            $norm = EbayAdsAccount::normSku($sku);
            $metric = $this->metricByItem[$lid] ?? null;
            if ($metric !== null && $metric['sku'] !== '' && EbayAdsAccount::normSku($metric['sku']) !== $norm) {
                $this->flagStale($row, $running ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW, 'sku_conflict', null, ['metrics_sku' => $metric['sku']]);

                continue;
            }

            $candidates = array_keys($this->liveBySku[$norm] ?? []);
            if ($candidates === []) {
                $this->flagStale($row, $running ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW, 'no_live_listing', null);

                continue;
            }
            if (count($candidates) > 1) {
                $this->flagStale($row, $running ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW, 'ambiguous_live_listings', null, ['live_listing_ids' => $candidates]);

                continue;
            }
            $new = $candidates[0];
            if ($new === $lid) {
                continue;
            }
            $this->hint($norm, $row, $new);

            if ($running) {
                // eBay owns this campaign. Only a person (or the ad-switch command) moves a RUNNING ad.
                $this->flagStale($row, ReconcilePlan::FLAG_OLD_RUNNING, 'relisted_running_ad_not_moved', $new);

                continue;
            }

            $this->resolveStale($row, $new);
        }
    }

    private function resolveStale(array $row, string $new): void
    {
        $id = (int) $row['id'];
        $status = self::status($row);
        $newRows = $this->rowsOf($new);

        if (self::isPlaceholder($row)) {
            $newRows !== []
                ? $this->archive($row, 'ghost_placeholder_superseded', $new)
                : $this->remap($row, $new, 'ghost_placeholder_relisted', 'placeholder');

            return;
        }
        if (! self::hasCampaign($row)) {
            $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'status_without_campaign_id', $new);

            return;
        }

        if (! in_array($status, self::DEAD_CAMPAIGN, true)) {
            if (! in_array($status, ['PAUSED', 'SYSTEM_PAUSED'], true)) {
                // SCHEDULED / ENDING_SOON / PENDING / anything eBay adds later may still be a live campaign: never auto-handled.
                $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'campaign_status_not_auto_handled', $new, ['seen_status' => $status]);

                return;
            }
            // PAUSED / SYSTEM_PAUSED: the row claims campaign membership, so ask eBay before touching it.
            $cid = trim((string) $row['campaign_id']);
            $old = $this->check($cid, trim((string) $row['listing_id']));
            if ($old === null) {
                $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'unverified', $new);

                return;
            }
            if ($old === true) {
                $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'old_ad_still_on_ebay', $new);

                return;
            }
            $inNew = $this->check($cid, $new, true); // live confirmation only: an archived / ended ad is no membership
            if ($inNew === null) {
                $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'unverified', $new);

                return;
            }
            if ($inNew === true) {
                // eBay confirms: gone from the old listing, present on the new one in the SAME campaign.
                $twin = null;
                foreach ($newRows as $nr) {
                    if (trim((string) $nr['campaign_id']) === $cid) {
                        $twin = $nr;
                    }
                }
                if ($twin !== null) {
                    $this->archive($row, 'ghost_campaign_row_superseded', $new);
                } else {
                    $this->remap($row, $new, 'campaign_membership_verified_on_ebay', 'keep_campaign');
                    foreach ($newRows as $nr) {
                        if (self::isPlaceholder($nr)) {
                            $this->archive($nr, 'redundant_placeholder_listing_has_campaign', $new);
                        }
                    }
                }

                return;
            }
            // Not on the old listing, not on the new one: the campaign row describes nothing on eBay any more.
        }

        $newRows !== []
            ? $this->archive($row, 'ghost_campaign_row_superseded', $new)
            : $this->remap($row, $new, 'ghost_campaign_row_relisted', 'clear_campaign');
    }

    private function check(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        if ($this->verifications >= $this->maxVerifications) {
            return null;
        }
        $this->verifications++;

        return $this->verifier->adExists($campaignId, $listingId, $liveOnly);
    }

    // ───────────────────────── phase 4: live listings that lost their ad in a relist ─────────────────────────

    private function phaseNewListings(?array $scope): void
    {
        $rowsBySku = [];
        foreach ($this->rows as $row) {
            if (trim((string) ($row['sku'] ?? '')) !== '') {
                $rowsBySku[EbayAdsAccount::normSku($row['sku'])][] = $row;
            }
        }

        foreach ($this->metricByItem as $item => $m) {
            if (! $m['live'] || $m['sku'] === '' || ! $this->listingInScope($item, $m['sku'], $scope)) {
                continue;
            }
            $this->plan->evaluatedListingIds[$item] = true;
            if ($this->hasLiveCampaign($item)) {
                continue;
            }

            $norm = EbayAdsAccount::normSku($m['sku']);
            $previous = [];
            foreach (array_keys($this->histBySku[$norm] ?? []) as $old) {
                if ($old !== $item && ! $this->isLive($old)) {
                    $previous[$old] = ['listing_id' => $old, 'source' => 'id_history'];
                }
            }
            foreach ($rowsBySku[$norm] ?? [] as $row) {
                $old = trim((string) $row['listing_id']);
                if ($old !== $item && ! $this->isLive($old)) {
                    $previous[$old] = [
                        'listing_id' => $old, 'source' => 'ad_row', 'campaign_id' => $row['campaign_id'] ?? null,
                        'campaign_name' => $row['campaign_name'] ?? null, 'campaign_status' => self::status($row),
                    ];
                }
            }
            foreach ($this->relistHints[$norm] ?? [] as $hint) {
                $previous[$hint['listing_id']] = $hint + ['source' => 'reconciler'];
            }
            if ($previous === []) {
                continue; // a brand new listing, not a relist: the normal Missing Ads flow covers it
            }

            $this->plan->flag([
                'type' => ReconcilePlan::FLAG_NEW_NO_CAMPAIGN,
                'reason' => 'relisted_without_campaign',
                'listing_id' => $item,
                'new_listing_id' => null,
                'sku' => $m['sku'],
                'campaign_id' => null,
                'campaign_name' => null,
                'ads_row_id' => null,
                'details' => ['previous_listings' => array_values($previous)],
            ]);
        }
    }

    // ───────────────────────── mutations of the in-memory state + plan ─────────────────────────

    private function hint(string $norm, array $row, string $new): void
    {
        $this->relistHints[$norm][] = [
            'listing_id' => trim((string) $row['listing_id']), 'new_listing_id' => $new,
            'campaign_id' => $row['campaign_id'] ?? null, 'campaign_name' => $row['campaign_name'] ?? null,
            'campaign_status' => self::status($row),
        ];
    }

    private function archive(array $row, string $reason, string $supersededBy): void
    {
        $id = (int) $row['id'];
        if (! isset($this->rows[$id])) {
            return;
        }
        $this->plan->actions[] = [
            'kind' => 'archive_row', 'row_id' => $id, 'listing_id' => trim((string) $row['listing_id']),
            'new_listing_id' => $supersededBy, 'sku' => trim((string) ($row['sku'] ?? '')), 'reason' => $reason,
            'expect' => $this->expect($row),
        ];
        $this->plan->bump('archived');
        $this->plan->bump('archived_'.$reason);
        unset($this->byListing[trim((string) $row['listing_id'])][$id], $this->rows[$id]);
    }

    /** @param  'placeholder'|'keep_campaign'|'clear_campaign'  $mode */
    private function remap(array $row, string $new, string $reason, string $mode): void
    {
        $id = (int) $row['id'];
        $old = trim((string) $row['listing_id']);
        $this->plan->actions[] = [
            'kind' => 'remap_row', 'row_id' => $id, 'listing_id' => $old, 'new_listing_id' => $new,
            'sku' => trim((string) ($row['sku'] ?? '')), 'reason' => $reason, 'mode' => $mode, 'expect' => $this->expect($row),
        ];
        $this->plan->bump('remapped');
        $this->plan->bump('remapped_'.$reason);

        unset($this->byListing[$old][$id]);
        $this->byListing[$new][$id] = true;
        $this->rows[$id]['listing_id'] = $new;
        if ($mode !== 'keep_campaign') {
            foreach (['campaign_id', 'campaign_name', 'funding_strategy', 'campaign_status', 'ad_id', 'bid_percentage'] as $c) {
                $this->rows[$id][$c] = null;
            }
        }
    }

    /** What the executor re-checks right before it writes, so a row the sync just changed is skipped, not clobbered. */
    private function expect(array $row): array
    {
        return [
            'listing_id' => trim((string) $row['listing_id']),
            'campaign_id' => trim((string) ($row['campaign_id'] ?? '')),
            'campaign_status' => self::status($row),
        ];
    }

    private function flagStale(array $row, string $type, string $reason, ?string $new, array $extra = []): void
    {
        $this->plan->flag([
            'type' => $type,
            'reason' => $reason,
            'listing_id' => trim((string) $row['listing_id']),
            'new_listing_id' => $new,
            'sku' => trim((string) ($row['sku'] ?? '')) ?: null,
            'campaign_id' => trim((string) ($row['campaign_id'] ?? '')) ?: null,
            'campaign_name' => $row['campaign_name'] ?? null,
            'ads_row_id' => (int) $row['id'],
            'details' => $extra + [
                'campaign_status' => self::status($row),
                'bid_percentage' => $row['bid_percentage'] ?? null,
                'listing_status' => $this->metricByItem[trim((string) $row['listing_id'])]['status'] ?? 'NOT_IN_METRICS',
            ],
        ]);
    }
}
