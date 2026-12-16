<?php

namespace App\Services\EbayAds;

use App\Support\Marketplace\EbayListingEnded;

/**
 * Works out, without writing anything, how the ad rows of one eBay account should follow relisted SKUs.
 *
 * Rules (each one exists to keep live eBay campaigns safe):
 *  - A listing is matched to its relist by the EXACT SKU only (case / spacing insensitive, never fuzzy: OPEN BOX, pack
 *    variants and parent SKUs are other products), and only when that SKU has exactly ONE live listing - or when eBay
 *    itself shows exactly one of several candidates holding an ad in the very same campaign.
 *  - A database row that says "listing X is in campaign C" proves nothing about eBay. A campaign row is only moved,
 *    retired or re-pointed after eBay (read-only GET) says the ad on the old listing is gone (no ad, or ARCHIVED / ENDED).
 *    An ad eBay still reports ACTIVE / PAUSED is never touched, whatever the database says.
 *  - A RUNNING campaign row is only retired when the operator switched that rule on; otherwise it is flagged with what
 *    eBay said. Nothing here ever writes to eBay: the campaign itself is never created, moved, paused or deleted.
 *  - "No campaign" placeholders hold no eBay membership at all; they are retired once their listing is gone for good.
 *  - Everything the planner cannot prove is flagged, not changed.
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

    /** @var array<string, array{sku: string, skus: array<string, string>, status: string, live: bool, price: float|null}> */
    private array $metricByItem = [];

    /** @var list<array{0: string, 1: string, 2: bool}> item, sku, live: one entry per metrics row */
    private array $metricRows = [];

    /** @var array<string, array<string, true>> normalized sku => live item ids */
    private array $liveBySku = [];

    /** @var array<string, array<string, string>> item id => [normalized sku => sku] */
    private array $histByItem = [];

    /** @var array<string, array<string, true>> normalized sku => item ids ever seen with that sku */
    private array $histBySku = [];

    /** @var array<string, true> */
    private array $knownSkus = [];

    /** @var array<string, array<string, true>> campaign id => normalized SKUs of its rows that have one */
    private array $skusByCampaign = [];

    /** @var array<string, list<array<string, mixed>>> normalized sku => old listings the plan moved / archived rows of */
    private array $relistHints = [];

    /** @var array<string, mixed> */
    private array $context = [];

    private int $verifications = 0;

    private int $now;

    private bool $retireDeadRunning;

    private int $graceDays;

    /**
     * @param  array{retire_dead_running?: bool, grace_days?: int, now?: int}  $options
     */
    public function __construct(
        private readonly EbayAdMembershipVerifier $verifier,
        private readonly int $maxVerifications = 150,
        array $options = [],
    ) {
        $this->retireDeadRunning = (bool) ($options['retire_dead_running'] ?? false);
        $this->graceDays = max(0, (int) ($options['grace_days'] ?? 3));
        $this->now = (int) ($options['now'] ?? time());
    }

    /**
     * @param  iterable<object|array>  $ads  every row of the account's campaign-ads table
     * @param  iterable<object|array>  $metrics  item_id, sku, listing_status (+ ebay_price) of the account's metrics table
     * @param  iterable<object|array>  $history  item_id, sku rows of ebay_listing_id_history
     * @param  callable(list<string>):array<string, list<string>>  $skuLookup  item id => SKUs found in order history & co
     * @param  array{row_ids: array<int,true>, listing_ids: array<string,true>, skus: array<string,true>}|null  $scope  null = everything
     * @param  array{product_skus?: list<string>, stock?: array<string, float|int>, previous_campaigns?: array<string, list<array<string, mixed>>>}  $context
     */
    public function plan(iterable $ads, iterable $metrics, iterable $history, callable $skuLookup, ?array $scope = null, array $context = []): ReconcilePlan
    {
        $this->reset();
        $this->context = $context;
        $this->index($ads, $metrics, $history);

        $this->phaseSkus($skuLookup, $scope);
        $this->phaseDuplicateCampaignRows($scope);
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
        $this->rows = $this->byListing = $this->metricByItem = $this->metricRows = $this->liveBySku = [];
        $this->histByItem = $this->histBySku = $this->knownSkus = $this->relistHints = $this->skusByCampaign = [];
        $this->context = [];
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

        foreach ($this->rows as $a) {
            $cid = trim((string) ($a['campaign_id'] ?? ''));
            $sku = trim((string) ($a['sku'] ?? ''));
            if ($cid !== '' && $sku !== '') {
                $this->skusByCampaign[$cid][EbayAdsAccount::normSku($sku)] = true;
            }
        }

        foreach ($metrics as $m) {
            $m = (array) $m;
            $item = trim((string) ($m['item_id'] ?? ''));
            if ($item === '') {
                continue;
            }
            $sku = trim((string) ($m['sku'] ?? ''));
            $status = (string) ($m['listing_status'] ?? '');
            $live = ! EbayListingEnded::isEnded($status) && ! EbayListingEnded::isNotListed($status);

            // An item id can carry several metrics rows (a variation listing has one per child SKU): live if any row is.
            $e = $this->metricByItem[$item] ?? ['sku' => '', 'skus' => [], 'status' => '', 'live' => false, 'price' => null];
            if ($sku !== '') {
                $e['skus'][EbayAdsAccount::normSku($sku)] = $sku;
            }
            if ($live || ! $e['live']) {
                $e['status'] = strtoupper(trim($status));
            }
            $e['live'] = $e['live'] || $live;
            if ($live && is_numeric($m['ebay_price'] ?? null) && (float) $m['ebay_price'] > 0) {
                $e['price'] = (float) $m['ebay_price'];
            }
            $this->metricByItem[$item] = $e;
            $this->metricRows[] = [$item, $sku, $live];

            if ($sku !== '') {
                $this->knownSkus[EbayAdsAccount::normSku($sku)] = true;
                if ($live) {
                    $this->liveBySku[EbayAdsAccount::normSku($sku)][$item] = true;
                }
            }
        }
        foreach ($this->metricByItem as $item => &$e) {
            $e['sku'] = count($e['skus']) === 1 ? reset($e['skus']) : '';
            if ($e['live']) {
                $this->plan->liveListingIds[$item] = true;
            }
        }
        unset($e);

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

        foreach ($this->context['product_skus'] ?? [] as $s) {
            if (trim((string) $s) !== '') {
                $this->knownSkus[EbayAdsAccount::normSku((string) $s)] = true;
            }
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

    /** The row has not been touched by any sync for the grace period (so it is not a row a sync is still working on). */
    private function pastGrace(array $row): bool
    {
        $ts = max((int) strtotime((string) ($row['updated_at'] ?? '')), (int) strtotime((string) ($row['created_at'] ?? '')));

        return $ts > 0 && $ts <= $this->now - $this->graceDays * 86400;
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
            $metricSkus = $this->metricByItem[$item]['skus'] ?? [];
            if (count($metricSkus) === 1) {
                $resolved[$id] = [reset($metricSkus), 'metrics'];
            } elseif (count($metricSkus) > 1) {
                $ambiguous[$id] = true; // a variation listing: one item id, several child SKUs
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
            $fromName = $this->skuFromCampaignName($this->rows[$id]);
            if ($fromName !== null) {
                $resolved[$id] = $fromName;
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

    /**
     * The campaign's own name, when it is a SKU:
     *  - "PARENT X": a parent campaign. X counts only when it is a SKU we know (never trust a free-text name blindly).
     *  - "X" / "X KW": a keyword campaign is named after the one SKU it advertises. X must be EXACTLY a SKU we know,
     *    and no other row of that campaign may carry a different SKU (one disagreeing sibling and it is ambiguous).
     *
     * @return array{0: string, 1: string}|null
     */
    private function skuFromCampaignName(array $row): ?array
    {
        $name = trim((string) preg_replace('/\s+KW$/i', '', trim((string) ($row['campaign_name'] ?? ''))));
        if ($name === '') {
            return null;
        }
        $norm = EbayAdsAccount::normSku($name);
        if (! isset($this->knownSkus[$norm])) {
            return null;
        }
        if (stripos($name, 'PARENT ') === 0) {
            return [$name, 'parent_campaign_name'];
        }
        $cid = trim((string) ($row['campaign_id'] ?? ''));
        $siblings = $cid !== '' ? array_keys($this->skusByCampaign[$cid] ?? []) : [];
        if ($cid === '' || array_diff($siblings, [$norm]) !== []) {
            return null;
        }

        return [$name, 'campaign_name_exact_sku'];
    }

    // ───────────────────────── phase 2a: exact duplicate campaign rows ─────────────────────────

    /** Two rows for the same listing in the same campaign mirror one ad: keep the best, archive the rest. */
    private function phaseDuplicateCampaignRows(?array $scope): void
    {
        $groups = [];
        foreach ($this->rows as $id => $row) {
            $cid = trim((string) ($row['campaign_id'] ?? ''));
            if ($cid !== '') {
                $groups[trim((string) $row['listing_id']).'|'.$cid][] = $row;
            }
        }
        foreach ($groups as $rows) {
            if (count($rows) < 2) {
                continue;
            }
            usort($rows, function ($a, $b) {
                $score = fn ($r) => (trim((string) ($r['ad_id'] ?? '')) !== '' ? 4 : 0) + (trim((string) ($r['sku'] ?? '')) !== '' ? 2 : 0) + (($r['bid_percentage'] ?? null) ? 1 : 0);

                return $score($b) <=> $score($a) ?: strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')) ?: (int) $b['id'] <=> (int) $a['id'];
            });
            $keeper = array_shift($rows);
            foreach ($rows as $dup) {
                if ($this->inScope($dup, $scope) || $this->inScope($keeper, $scope)) {
                    $this->plan->bump('duplicate_campaign_row');
                    $this->plan->evaluatedRowIds[(int) $dup['id']] = true;
                    $this->archive($dup, 'duplicate_campaign_row', trim((string) $keeper['listing_id']));
                }
            }
        }
    }

    // ───────────────────────── phase 2b: duplicate / redundant no-campaign rows ─────────────────────────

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
            $norm = EbayAdsAccount::normSku($sku);
            $running = self::status($row) === 'RUNNING'; // RUNNING counts even if campaign_id is blank: never touched

            // The metrics row of this very listing names other SKUs: the row and the listing disagree. Never guess.
            $metricSkus = $this->metricByItem[$lid]['skus'] ?? [];
            if ($sku !== '' && $metricSkus !== [] && ! isset($metricSkus[$norm])) {
                $this->flagStale($row, $running ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW, 'sku_conflict', null, ['metrics_sku' => implode(' | ', $metricSkus)]);

                continue;
            }

            $candidates = $sku !== '' ? array_keys($this->liveBySku[$norm] ?? []) : [];
            if (count($candidates) === 1) {
                $this->hint($norm, $row, $candidates[0]);
            }

            if (self::isPlaceholder($row)) {
                $this->staleNoCampaignRow($row, $candidates);
            } else {
                $this->staleCampaignRow($row, $candidates, $running);
            }
        }
    }

    /**
     * A row with no campaign says nothing about eBay, so there is nothing to protect: it follows its relist when there is
     * exactly one, and is retired (after the grace period) when its listing is gone for good.
     *
     * @param  list<string>  $candidates  live listing ids of the row's exact SKU
     */
    private function staleNoCampaignRow(array $row, array $candidates): void
    {
        if (count($candidates) === 1) {
            $new = $candidates[0];
            $this->rowsOf($new) !== []
                ? $this->archive($row, 'ghost_placeholder_superseded', $new)
                : $this->remap($row, $new, 'ghost_placeholder_relisted', 'placeholder');

            return;
        }
        if (! $this->pastGrace($row)) {
            unset($this->plan->evaluatedRowIds[(int) $row['id']]); // not decided yet: an open item on it must stay open
            $this->plan->bump('placeholders_in_grace_period');

            return;
        }
        $reason = $candidates === [] ? 'stale_placeholder_no_live_listing' : 'stale_placeholder_superseded_by_relists';

        // The database says the listing is gone. With eBay reachable, ask: the metrics table can lag behind or lose an item id.
        $verified = false;
        if (! $this->verifier instanceof NullAdMembershipVerifier) {
            $state = $this->listingState(trim((string) $row['listing_id']));
            if ($state === null) {
                unset($this->plan->evaluatedRowIds[(int) $row['id']]); // eBay could not answer: decide in a later run
                $this->plan->bump('placeholders_unverified');

                return;
            }
            if ($state === EbayAdMembershipVerifier::LISTING_LIVE) {
                $this->plan->bump('placeholders_live_on_ebay');
                $this->flagStale($row, ReconcilePlan::FLAG_GHOST_ROW, 'listing_live_on_ebay_but_not_in_metrics', null, ['ebay_listing_state' => $state]);

                return;
            }
            $verified = true;
            $this->plan->bump('verify_listing_gone');
        }
        $this->plan->bump('stale_placeholders_retired');
        $this->archive($row, $reason, $candidates[0] ?? '', $verified);
    }

    /** One listing-state lookup, counted against the budget; null when unknown or the budget is spent. */
    private function listingState(string $listingId): ?string
    {
        if ($this->verifications >= $this->maxVerifications) {
            $this->plan->bump('verify_budget_exhausted');

            return null;
        }
        $this->verifications++;

        return $this->verifier->listingState($listingId);
    }

    /**
     * @param  list<string>  $candidates  live listing ids of the row's exact SKU
     */
    private function staleCampaignRow(array $row, array $candidates, bool $running): void
    {
        $status = self::status($row);
        $lid = trim((string) $row['listing_id']);
        $cid = trim((string) ($row['campaign_id'] ?? ''));
        $flagType = $running ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW;

        if (! self::hasCampaign($row)) {
            $this->flagStale($row, $flagType, 'status_without_campaign_id', $candidates[0] ?? null);

            return;
        }

        // The database itself says the campaign is over: nothing on eBay is at stake.
        if (in_array($status, self::DEAD_CAMPAIGN, true)) {
            if (count($candidates) === 1) {
                $this->rowsOf($candidates[0]) !== []
                    ? $this->archive($row, 'ghost_campaign_row_superseded', $candidates[0])
                    : $this->remap($row, $candidates[0], 'ghost_campaign_row_relisted', 'clear_campaign');
            } else {
                $this->archive($row, 'ended_campaign_row_listing_gone', $candidates[0] ?? '');
            }

            return;
        }

        if (! in_array($status, self::LIVE_CAMPAIGN, true)) {
            // SCHEDULED / ENDING_SOON / PENDING / anything eBay adds later may still be a live campaign: never auto-handled.
            $this->flagStale($row, $flagType, 'campaign_status_not_auto_handled', $candidates[0] ?? null, ['seen_status' => $status]);

            return;
        }

        // RUNNING / PAUSED / SYSTEM_PAUSED: the row claims campaign membership, so ask eBay about the OLD ad first.
        $old = $this->adState($cid, $lid);
        if ($old === null) {
            $this->flagStale($row, $flagType, 'unverified', $candidates[0] ?? null);

            return;
        }
        if ($old === EbayAdMembershipVerifier::STATE_LIVE) {
            // eBay still has a live ad on a listing the database thinks is gone (temporarily inactive?): a person decides.
            $this->flagStale($row, $flagType, 'old_ad_still_live_on_ebay', $candidates[0] ?? null, ['ebay_ad_state' => $old]);

            return;
        }

        // eBay confirms the ad on the old listing is gone (archived, ended or absent).
        if ($running && ! $this->retireDeadRunning) {
            $this->plan->bump('running_dead_ad_rows_held_back');
            $this->flagStale($row, $flagType, 'running_campaign_ad_gone_on_ebay', $candidates[0] ?? null, [
                'ebay_ad_state' => $old, 'live_listing_ids' => $candidates, 'would_retire_if_rule_enabled' => true,
            ]);

            return;
        }

        $target = $this->relistTarget($cid, $candidates);
        if ($target === false) {
            $this->flagStale($row, $flagType, 'unverified', null);

            return;
        }
        if ($target === null) {
            $this->plan->bump('verified_dead_ad_rows');
            $reason = count($candidates) > 1 ? 'verified_dead_ad_row_ambiguous_relist' : 'verified_dead_ad_row_listing_gone';
            $this->archive($row, $reason, '', true);

            return;
        }

        $this->resolveVerifiedRelist($row, $target, $cid, $old);
    }

    /**
     * The one live listing the old ad moved to: the only live listing of the exact SKU - or, when the SKU has several,
     * the only one eBay shows with a live ad in the very same campaign.
     *
     * @param  list<string>  $candidates
     * @return string|null|false  listing id; null = no unique target; false = eBay could not be asked
     */
    private function relistTarget(string $campaignId, array $candidates): string|null|false
    {
        if (count($candidates) === 1) {
            return $candidates[0];
        }
        if ($candidates === []) {
            return null;
        }
        $match = [];
        foreach ($candidates as $c) {
            $r = $this->check($campaignId, $c, true);
            if ($r === null) {
                return false;
            }
            if ($r === true) {
                $match[] = $c;
            }
        }
        if (count($match) === 1) {
            $this->plan->bump('relist_disambiguated_by_campaign');

            return $match[0];
        }

        return null;
    }

    private function resolveVerifiedRelist(array $row, string $new, string $cid, string $oldState): void
    {
        $newRows = $this->rowsOf($new);
        $inNew = $this->check($cid, $new, true); // live confirmation only: an archived / ended ad is no membership
        if ($inNew === null) {
            $this->flagStale($row, self::status($row) === 'RUNNING' ? ReconcilePlan::FLAG_OLD_RUNNING : ReconcilePlan::FLAG_GHOST_ROW, 'unverified', $new);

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
                $this->archive($row, 'ghost_campaign_row_superseded', $new, true);
            } else {
                $this->remap($row, $new, 'campaign_membership_verified_on_ebay', 'keep_campaign', true);
                foreach ($newRows as $nr) {
                    if (self::isPlaceholder($nr)) {
                        $this->archive($nr, 'redundant_placeholder_listing_has_campaign', $new, true);
                    }
                }
            }

            return;
        }
        // Not on the old listing, not on the new one: the campaign row describes nothing on eBay any more.
        $newRows !== []
            ? $this->archive($row, 'ghost_campaign_row_superseded', $new, true)
            : $this->remap($row, $new, 'ghost_campaign_row_relisted', 'clear_campaign', true);
    }

    /** One ad-state lookup, counted against the budget; null when unknown or the budget is spent. */
    private function adState(string $campaignId, string $listingId): ?string
    {
        if ($this->verifications >= $this->maxVerifications) {
            $this->plan->bump('verify_budget_exhausted');

            return null;
        }
        $this->verifications++;
        $state = $this->verifier->adState($campaignId, $listingId);
        $this->plan->bump('verify_'.($state ?? 'unknown'));

        return $state;
    }

    private function check(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        if ($this->verifications >= $this->maxVerifications) {
            $this->plan->bump('verify_budget_exhausted');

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

        $seen = [];
        foreach ($this->metricRows as [$item, $sku, $live]) {
            if (! $live || $sku === '' || isset($seen[$item.'|'.EbayAdsAccount::normSku($sku)]) || ! $this->listingInScope($item, $sku, $scope)) {
                continue;
            }
            $seen[$item.'|'.EbayAdsAccount::normSku($sku)] = true;
            $this->plan->evaluatedListingIds[$item] = true;
            if ($this->hasLiveCampaign($item)) {
                continue;
            }

            $norm = EbayAdsAccount::normSku($sku);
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
            // Rows the reconciler retired in an earlier run keep their campaign in the audit trail.
            foreach ($this->context['previous_campaigns'][$norm] ?? [] as $p) {
                $old = (string) $p['listing_id'];
                if ($old === $item || $this->isLive($old)) {
                    continue;
                }
                if (! isset($previous[$old])) {
                    $previous[$old] = $p + ['source' => 'audit_trail'];
                } elseif (trim((string) ($previous[$old]['campaign_id'] ?? '')) === '') {
                    $previous[$old] = $previous[$old] + $p; // the id history knows the listing, the audit trail knows its campaign
                    $previous[$old]['campaign_id'] = $p['campaign_id'];
                    $previous[$old]['campaign_name'] = $p['campaign_name'];
                    $previous[$old]['campaign_status'] = $p['campaign_status'];
                    $previous[$old]['source'] = 'audit_trail';
                }
            }
            if ($previous === []) {
                continue; // a brand new listing, not a relist: the normal Missing Ads flow covers it
            }

            [$reason, $enroll] = $this->enrollment($item, $norm, $rowsBySku);
            $oldCampaign = $this->oldCampaignView(array_values($previous));
            $this->plan->flag([
                'type' => ReconcilePlan::FLAG_NEW_NO_CAMPAIGN,
                'reason' => $reason,
                'listing_id' => $item,
                'new_listing_id' => null,
                'sku' => $sku,
                'campaign_id' => null,
                'campaign_name' => $oldCampaign['campaign_name'] ?? null,
                'ads_row_id' => null,
                'details' => ['previous_listings' => array_values($previous), 'enrollment' => $enroll, 'old_campaign' => $oldCampaign],
            ]);
        }
    }

    /**
     * Would the approved auto-enrollment (ebay:auto-enroll-eligible / ebay2:auto-enroll-eligible) pick this listing up?
     * Same conditions it uses: eBay recommends an ad, ACTIVE, a price, stock. The reconciler never enrolls anything itself.
     *
     * @param  array<string, list<array<string, mixed>>>  $rowsBySku
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function enrollment(string $item, string $norm, array $rowsBySku): array
    {
        $own = [];
        foreach ($this->rowsOf($item) as $r) {
            $own = $r;
            if (self::isPlaceholder($r)) {
                break;
            }
        }
        $stock = $this->context['stock'][$norm] ?? null;
        $price = $this->metricByItem[$item]['price'] ?? (is_numeric($own['price'] ?? null) ? (float) $own['price'] : null);
        $promote = strtoupper(trim((string) ($own['promote_with_ad'] ?? '')));
        $info = ['ad_row' => $own !== [], 'promote_with_ad' => $promote ?: null, 'stock' => $stock, 'price' => $price];

        if ($own === []) {
            return ['no_ad_row_yet', $info];
        }
        if ($promote !== 'RECOMMENDED') {
            return ['not_recommended_by_ebay', $info];
        }
        if ($price === null || $price <= 0) {
            return ['no_price_for_enrollment', $info];
        }
        if ($stock === null) {
            return ['stock_unknown', $info];
        }
        if ((float) $stock <= 0) {
            return ['awaiting_stock', $info];
        }

        return ['awaiting_auto_enroll', $info];
    }

    /**
     * What eBay says about the campaign the old listing was in (first previous listing that knew a campaign).
     *
     * @param  list<array<string, mixed>>  $previous
     * @return array<string, mixed>
     */
    private function oldCampaignView(array $previous): array
    {
        foreach ($previous as $p) {
            $cid = trim((string) ($p['campaign_id'] ?? ''));
            if ($cid === '') {
                continue;
            }
            $view = ['campaign_id' => $cid, 'campaign_name' => $p['campaign_name'] ?? null, 'db_status' => $p['campaign_status'] ?? null];
            if ($this->verifications < $this->maxVerifications) {
                $this->verifications++;
                $view['ebay_status'] = $this->verifier->campaignStatus($cid);
            }

            return $view;
        }

        return [];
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

    private function archive(array $row, string $reason, string $supersededBy, bool $verified = false): void
    {
        $id = (int) $row['id'];
        if (! isset($this->rows[$id])) {
            return;
        }
        $this->plan->actions[] = [
            'kind' => 'archive_row', 'row_id' => $id, 'listing_id' => trim((string) $row['listing_id']),
            'new_listing_id' => $supersededBy !== '' ? $supersededBy : null, 'sku' => trim((string) ($row['sku'] ?? '')), 'reason' => $reason,
            'verified' => $verified, 'expect' => $this->expect($row),
        ];
        $this->plan->bump('archived');
        $this->plan->bump('archived_'.$reason);
        $this->plan->dropFlagsOfRow($id);
        unset($this->byListing[trim((string) $row['listing_id'])][$id], $this->rows[$id]);
    }

    /** @param  'placeholder'|'keep_campaign'|'clear_campaign'  $mode */
    private function remap(array $row, string $new, string $reason, string $mode, bool $verified = false): void
    {
        $id = (int) $row['id'];
        $old = trim((string) $row['listing_id']);
        $this->plan->actions[] = [
            'kind' => 'remap_row', 'row_id' => $id, 'listing_id' => $old, 'new_listing_id' => $new,
            'sku' => trim((string) ($row['sku'] ?? '')), 'reason' => $reason, 'mode' => $mode, 'verified' => $verified, 'expect' => $this->expect($row),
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
