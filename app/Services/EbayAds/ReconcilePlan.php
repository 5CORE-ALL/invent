<?php

namespace App\Services\EbayAds;

/**
 * What the reconciler would do. Built without writing anything, so a dry run is just "build the plan and print it".
 */
final class ReconcilePlan
{
    public const FLAG_GHOST_ROW = 'GHOST_ROW';
    public const FLAG_MISSING_SKU = 'MISSING_SKU';
    public const FLAG_OLD_RUNNING = 'OLD_RUNNING_ON_INACTIVE';
    public const FLAG_NEW_NO_CAMPAIGN = 'NEW_LISTING_NO_CAMPAIGN';

    /**
     * Ordered changes. Each: [kind => sku_fill|archive_row|remap_row, row_id, listing_id, new_listing_id, sku, reason,
     * + remap: mode => keep_campaign|clear_campaign|placeholder, expect => [listing_id, campaign_id, campaign_status]].
     *
     * @var list<array<string, mixed>>
     */
    public array $actions = [];

    /**
     * Review-queue findings (nothing is changed for these). Keyed by fingerprint.
     * Each: [type, reason, listing_id, new_listing_id, sku, campaign_id, campaign_name, ads_row_id, details].
     *
     * @var array<string, array<string, mixed>>
     */
    public array $flags = [];

    /** ad row id => true for every ad row this run actually looked at (open queue items on them may be resolved). */
    public array $evaluatedRowIds = [];

    /** live listing id => true for every live listing checked for a missing campaign. */
    public array $evaluatedListingIds = [];

    /** item id => true for every live listing of the account (open "new listing" items on others are resolved). */
    public array $liveListingIds = [];

    /** @var array<string, int> */
    public array $stats = [];

    public function bump(string $key, int $by = 1): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $by;
    }

    /** @param  array<string, mixed>  $flag */
    public function flag(array $flag): void
    {
        $fp = self::fingerprint($flag);
        if (! isset($this->flags[$fp])) {
            $this->flags[$fp] = $flag + ['fingerprint' => $fp];
            $this->bump('flag_'.strtolower((string) $flag['type']));
        }
    }

    /** @param  array<string, mixed>  $flag */
    public static function fingerprint(array $flag): string
    {
        $type = (string) $flag['type'];
        $parts = $type === self::FLAG_NEW_NO_CAMPAIGN
            ? [$type, $flag['listing_id'] ?? '']
            : [$type, $flag['ads_row_id'] ?? '', $flag['listing_id'] ?? '', $flag['campaign_id'] ?? ''];

        return sha1(implode('|', $parts));
    }

    /** @return array<string, int> actions per kind */
    public function actionCounts(): array
    {
        $out = [];
        foreach ($this->actions as $a) {
            $out[$a['kind']] = ($out[$a['kind']] ?? 0) + 1;
        }

        return $out;
    }
}
