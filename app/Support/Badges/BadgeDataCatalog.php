<?php

namespace App\Support\Badges;

use App\Models\BadgeData;
use App\Models\TeamMemberKpi;

class BadgeDataCatalog
{
    public const KEY_PREFIX = 'badge:';

    /**
     * @return array<string, string>
     */
    public static function pageTitles(): array
    {
        return [
            'all-marketplace-master' => 'All Marketplace Master',
            'forecast-analysis' => 'Forecast Analysis',
            'potential-sale-loss' => 'Potential Sale Loss',
            'on-sea-transit' => 'On Sea Transit',
            'video-master' => 'Video Master',
            'videos-master' => 'Videos',
            'raw-images' => 'Raw Images',
            'raw-images-batch-coo' => 'Raw Images (Batch +COO)',
            'raw-images-hero-2' => 'Hero Image 2',
            'video-ads-master' => 'Video Request & Check',
            'customer-care' => 'Customer Care',
            'account-health' => 'Account Health',
            'verify-adjust' => 'Verify / Adjust',
            'purchase-contract' => 'Purchase Contract',
            'pricing-errors-fix' => 'Pricing Errors Fix',
            'compliance-master' => 'Compliance Masters',
            'lmp-missing' => 'LMP Missing',
            'missing-listing' => 'Missing Listing',
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function fieldLabels(): array
    {
        return [
            'all-marketplace-master' => [
                'channels' => 'Channels',
                'l30_sales' => 'Sales',
                'y_sales' => 'Y Sales',
                'y_pft' => 'Y PFT',
                'y_npft' => 'Y NPFT',
                'y_npft_amt' => 'Y NPFT',
                'y_npft_pct' => 'yNprft%',
                'y_groi_pct' => 'YGroi%',
                'y_nroi_pct' => 'YNROI%',
                'today_sales' => 'Today Sales',
                't_orders' => 'Today Orders',
                't_npft_pct' => 'Today Nprft%',
                't_groi_pct' => 'Today Groi%',
                't_nroi_pct' => 'Today NROI%',
                't_ads_pct' => 'Today Ads%',
                't_spend' => 'Today Spend',
                'y_spend' => 'Y Spend',
                't_views' => 'Today Views',
                'p_sales' => 'P-Sales',
                'p_orders' => 'Projected Orders',
                'p_ads_pct' => 'Projected Ads%',
                'p_views' => 'Projected Views',
                'l30_orders' => 'Orders',
                'gprofit_pct' => 'GPFT',
                'g_roi' => 'G ROI',
                'ad_spend' => 'Spend',
                'ads_pct' => 'TACOS',
                'total_views' => 'Views',
                'cvr_pct' => 'CVR',
                'net_profit' => 'NPFT $',
                'npft_pct' => 'NPFT %',
                'p_npft_pct' => 'P-Npft%',
                'p_npft_amt' => 'P NPFT',
                'p_nroi_pct' => 'P-NROI%',
                'n_roi' => 'NROI',
                'clicks' => 'Clicks',
                'map' => 'Map',
                'nmap' => 'N Map',
                'missing_l' => 'Missing L',
                'inventory_value_amazon' => 'Inv',
                'inv_at_lp' => 'Inv@LP',
                'inv_at_sp' => 'Inv@SP',
                'tat' => 'TAT',
                'avg_rating' => 'Reviews',
                'total_reviews' => 'Review count',
                'seller_avg_rating' => 'Seller rating',
                'seller_total_reviews' => 'Seller review count',
            ],
            'on-sea-transit' => [
                'pre_load' => 'Pre-Load',
                'on_sea' => 'On Sea',
                'landed' => 'Landed',
                'transit' => 'Transit',
                'total_value' => 'Total value',
                'due' => 'Due',
                'value' => 'Value',
            ],
            'forecast-analysis' => [
                'total_msl_c' => 'MSL LP',
                'total_msl_sp_amz' => 'MSL SP',
                'total_inv_value' => 'INV',
                'total_lp_value' => 'LP',
                'total_order_value' => 'Ord',
                'total_minimal_msl' => 'Missing',
                'total_mip_value' => 'MIP',
                'total_r2s_value' => 'R2S',
                'total_transit_value' => 'Trn',
                'total_cbm' => 'CBM',
                'zero_stock_pct' => 'Zero stock %',
            ],
            'potential-sale-loss' => [
                'monthly_loss' => 'Monthly loss',
                'daily_loss' => 'Daily loss',
                'monthly_loss_inr' => 'Monthly loss (₹)',
                'daily_loss_inr' => 'Daily loss (₹)',
            ],
            'video-master' => [
                'products' => 'Products',
                'with_video' => 'With video',
                'missing_video' => 'Missing video',
            ],
            'videos-master' => [
                'sku_count' => 'SKUs',
                'missing_po' => 'Missing PO',
                'missing_shop' => 'Missing Shop',
                'missing_howto' => 'Missing HowTo',
                'missing_setup' => 'Missing Setup',
                'missing_ts' => 'Missing TS',
                'missing_bs' => 'Missing BS',
                'missing_pb' => 'Missing PB',
                'missing_wh' => 'Missing PWV',
            ],
            'raw-images' => [
                'sku_count' => 'SKUs',
                'with_raw_image' => 'With raw image',
                'image' => 'Image',
                'missing' => 'Missing Raw Images',
            ],
            'raw-images-batch-coo' => [
                'sku_count' => 'SKUs',
                'with_raw_image' => 'With Batch +COO',
                'image' => 'Image',
                'missing' => 'Missing Batch +COO',
            ],
            'raw-images-hero-2' => [
                'sku_count' => 'SKUs',
                'with_raw_image' => 'With hero image 2',
                'image' => 'Image',
                'missing' => 'Missing Hero Image 2',
            ],
            'video-ads-master' => [
                'required' => 'Required',
                'sku' => 'SKU',
                'parent' => 'Parent',
                'group' => 'Group',
                'available' => 'Available',
                'missing' => 'Missing',
            ],
            'customer-care' => [
                'pending_messages' => 'Messages pending',
                'pending_followups' => 'Pending follow-ups',
                'active_issues' => 'Active issues',
                'dispatch_issues' => 'Dispatch issues',
                'qc_issues' => 'QC PKG issues',
                'label_issues' => 'Label/ Shipping Issues',
                'l30_issue_rows' => 'L30 issue rows',
            ],
            'account-health' => [
                'cc_red' => 'CC Health Red',
                'cc_yellow' => 'CC Health Yellow',
                'cc_green' => 'CC Health Green',
                'cc_unrated' => 'CC Health Unrated',
                'ship_red' => 'Shipping Health Red',
                'ship_yellow' => 'Shipping Health Yellow',
                'ship_green' => 'Shipping Health Green',
                'ship_unrated' => 'Shipping Health Unrated',
            ],
            'verify-adjust' => [
                'verified' => 'Verified',
                'unverified' => 'Unverified',
                'total' => 'Inventory rows',
            ],
            'purchase-contract' => [
                'o_amount' => 'O Amount',
                'advance' => 'Advance',
                'balance' => 'Balance',
                'po_count' => 'PO count',
            ],
            'pricing-errors-fix' => [
                'groi_lt40' => 'GROI <40%',
                'npft_lt10' => 'NPFT <10%',
            ],
            'compliance-master' => [
                'missing_any' => 'Compliance-M',
                'missing_battery' => 'Battery',
                'missing_wireless' => 'Wireless',
                'missing_electric' => 'Electric',
                'missing_gcc' => 'GCC',
                'missing_rohs' => 'RoHS',
                'missing_blanket' => 'Blanket',
                'missing_bluetooth' => 'Bluetooth',
                'missing_logo' => 'Logo',
                'missing_graph' => 'Graph',
                'missing_tsp' => 'TSP',
                'missing_batch' => 'Batch',
                'missing_energy_star_registration' => 'Energy Star',
                'missing_us_energy_efficiency_label' => 'US Energy',
            ],
            'lmp-missing' => [
                'lmp_missing' => 'LMP M.',
            ],
            'missing-listing' => [
                'missing_l' => 'Missing L (all)',
                'missing_l_inv' => 'Missing L > 0 (with inventory)',
            ],
        ];
    }

    /**
     * Metrics that must always show the live figure of their source page instead of the last saved snapshot.
     *
     * "Missing L" is the Missing Listing total (SKUs with inventory above 0, the same number as the sidebar
     * Missing Listing badge and the default badge on the Missing Listing page). The old snapshot on
     * all-marketplace-master was the Active Channel "Miss" column sum, a different (stale) measure.
     *
     * @return array<string, int>
     */
    public static function liveOverrides(string $pageName): array
    {
        try {
            if ($pageName === 'all-marketplace-master' || $pageName === 'missing-listing') {
                // Only override when the totals are really known; never replace a number with a fake 0.
                $totals = \App\Support\Marketplace\ListingChannelCounts::knownMissingLTotals();
                if ($totals === null) {
                    return [];
                }
                if ($pageName === 'all-marketplace-master') {
                    return ['missing_l' => $totals['inv']];
                }

                return ['missing_l' => $totals['all'], 'missing_l_inv' => $totals['inv']];
            }
        } catch (\Throwable $e) {
            // fall back to the saved snapshot
        }

        return [];
    }

    /** Saved badge data of a page with the live overrides applied. */
    public static function dataForPage(string $pageName): array
    {
        return array_merge(BadgeData::dataForPage($pageName), self::liveOverrides($pageName));
    }

    public static function makeKey(string $pageName, string $field): string
    {
        return self::KEY_PREFIX.$pageName.'|'.$field;
    }

    /**
     * @return array{page: string, field: string}|null
     */
    public static function parseKey(?string $stored): ?array
    {
        if (! $stored || ! str_starts_with($stored, self::KEY_PREFIX)) {
            return null;
        }

        $rest = substr($stored, strlen(self::KEY_PREFIX));
        $pos = strpos($rest, '|');
        if ($pos === false) {
            return null;
        }

        return [
            'page' => substr($rest, 0, $pos),
            'field' => substr($rest, $pos + 1),
        ];
    }

    public static function labelFor(string $pageName, string $field): string
    {
        $page = self::pageTitles()[$pageName] ?? self::humanize($pageName);
        $fieldLabel = self::fieldLabels()[$pageName][$field] ?? self::humanize($field);

        return $page.' · '.$fieldLabel;
    }

    public static function humanize(string $value): string
    {
        return ucwords(str_replace('_', ' ', $value));
    }

    /**
     * Whether a lower value is "better" for status-dot coloring
     * (green when decreasing, red when increasing).
     */
    public static function isLowerBetter(string $pageName, string $field): bool
    {
        $f = strtolower($field);

        // Pricing Errors Fix — lower count of weak-margin rows is better
        if ($pageName === 'pricing-errors-fix' && in_array($f, ['groi_lt40', 'npft_lt10'], true)) {
            return true;
        }

        $lowerNeedles = [
            'missing', 'unverified', 'due', 'pending', 'issue', 'red',
            'zero_stock', 'unrated', 'acos', 'tcos', 'ads_pct', 'loss',
        ];
        foreach ($lowerNeedles as $needle) {
            if (str_contains($f, $needle)) {
                return true;
            }
        }

        // Explicit higher-is-worse fields. TAT is months of stock (inv ÷ sales).
        if (in_array($f, ['nmap', 'missing_l', 'missing_video', 'tat', 't_spend', 'y_spend'], true)) {
            return true;
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function allCatalogOptions(): array
    {
        $out = [];
        $seen = [];

        $rows = BadgeData::query()->orderBy('page_name')->get()->keyBy('page_name');

        // Every known page + badge is listed, even when its snapshot has not been saved yet
        // (value shows "—" until the page's badges are calculated).
        foreach (self::fieldLabels() as $page => $fields) {
            $row = $rows->get($page);
            $data = array_merge($row && is_array($row->data) ? $row->data : [], self::liveOverrides($page));
            $updated = $row?->updated_at?->toDateTimeString();

            foreach (array_keys($fields) as $field) {
                $value = $data[$field] ?? null;
                if (! is_scalar($value) && $value !== null) {
                    $value = null;
                }
                $seen[$page.'|'.$field] = true;
                $out[] = self::optionPayload($page, (string) $field, $value, $updated, false);
            }
        }

        // Plus any extra metric saved in badges_data that has no friendly label yet.
        foreach ($rows as $row) {
            $data = array_merge(is_array($row->data) ? $row->data : [], self::liveOverrides($row->page_name));
            $updated = $row->updated_at?->toDateTimeString();

            foreach ($data as $field => $value) {
                if (! is_scalar($value) && $value !== null) {
                    continue;
                }
                if (isset($seen[$row->page_name.'|'.$field])) {
                    continue;
                }

                $out[] = self::optionPayload($row->page_name, (string) $field, $value, $updated, false);
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public static function optionPayload(
        string $page,
        string $field,
        mixed $value = null,
        ?string $updatedAt = null,
        bool $lookup = true
    ): array {
        if ($value === null && $lookup) {
            $value = self::dataForPage($page)[$field] ?? null;
        }

        return [
            'key' => self::makeKey($page, $field),
            'page' => $page,
            'field' => $field,
            'page_label' => self::pageTitles()[$page] ?? self::humanize($page),
            'field_label' => self::fieldLabels()[$page][$field] ?? self::humanize($field),
            'label' => self::labelFor($page, $field),
            'value' => $value,
            'value_display' => self::formatDisplay($page, $field, $value),
            'updated_at' => $updatedAt,
        ];
    }

    public static function formatDisplay(string $page, string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($page === 'all-marketplace-master') {
            return self::formatAllMarketplaceMaster($field, $value);
        }

        if ($page === 'on-sea-transit') {
            return self::formatOnSeaTransit($field, $value);
        }

        if ($page === 'forecast-analysis') {
            return self::formatForecastAnalysis($field, $value);
        }

        if ($page === 'potential-sale-loss' && is_numeric($value)) {
            $prefix = str_ends_with($field, '_inr') ? '₹' : '$';

            return $prefix.number_format((float) $value, 0);
        }

        if (is_numeric($value)) {
            return is_float($value + 0) && floor((float) $value) != (float) $value
                ? number_format((float) $value, 2)
                : number_format((float) $value);
        }

        return (string) $value;
    }

    private static function formatAllMarketplaceMaster(string $field, mixed $value): string
    {
        $n = (float) $value;

        return match ($field) {
            'channels', 'l30_orders', 't_orders', 't_views', 'p_orders', 'p_views', 'clicks', 'map', 'nmap', 'missing_l', 'total_reviews', 'seller_total_reviews'
                => number_format((int) round($n)),
            'y_sales' => $n > 0 ? '$'.number_format((int) round($n)) : 'NYS',
            'y_pft', 'y_npft', 'y_npft_amt' => $n != 0.0 ? '$'.number_format((int) round($n)) : 'NYS',
            'today_sales', 'l30_sales', 'p_sales', 'p_npft_amt', 'ad_spend', 'net_profit', 'inventory_value_amazon', 'inv_at_lp', 'inv_at_sp'
                => '$'.number_format((int) round($n)),
            'gprofit_pct', 'ads_pct', 'npft_pct', 'p_npft_pct', 'p_nroi_pct', 'y_npft_pct', 'y_groi_pct', 'y_nroi_pct', 't_npft_pct', 't_groi_pct', 't_nroi_pct', 't_ads_pct', 'p_ads_pct', 'g_roi', 'n_roi' => number_format($n, 1).'%',
            'cvr_pct' => $value === null ? '-' : number_format($n, 2).'%',
            'tat' => $n > 0 ? number_format($n, 2) : '0',
            'avg_rating', 'seller_avg_rating' => number_format($n, 1).' ★',
            'total_views' => number_format((int) round($n)),
            default => self::formatNumericFallback($value),
        };
    }

    private static function formatOnSeaTransit(string $field, mixed $value): string
    {
        if (in_array($field, ['pre_load', 'on_sea', 'landed', 'transit'], true)) {
            return number_format((int) round((float) $value));
        }

        return '$'.number_format((float) $value, 0);
    }

    private static function formatForecastAnalysis(string $field, mixed $value): string
    {
        if ($field === 'zero_stock_pct') {
            return number_format((int) round((float) $value)).'%';
        }

        if ($field === 'total_cbm') {
            return number_format((int) round((float) $value));
        }

        $n = (float) $value;
        if (! is_finite($n)) {
            return '0';
        }

        return '$'.number_format((int) round($n / 1000)).'K';
    }

    private static function formatNumericFallback(mixed $value): string
    {
        if (! is_numeric($value)) {
            return (string) $value;
        }

        $n = (float) $value;

        return floor($n) == $n
            ? number_format((int) $n)
            : number_format($n, 2);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function resolveAssignments(TeamMemberKpi $record): array
    {
        $assigned = [];

        for ($k = 1; $k <= 5; $k++) {
            $stored = $record->{"kpi_{$k}_value"};
            $parsed = self::parseKey($stored);
            if (! $parsed) {
                continue;
            }

            $live = self::dataForPage($parsed['page'])[$parsed['field']] ?? null;
            $assigned[] = array_merge(
                self::optionPayload($parsed['page'], $parsed['field'], $live),
                [
                    'slot' => $k,
                    'label' => $record->{"kpi_{$k}_label"} ?: self::labelFor($parsed['page'], $parsed['field']),
                ]
            );
        }

        return $assigned;
    }

    public static function isValidCatalogKey(string $key): bool
    {
        $parsed = self::parseKey($key);
        if (! $parsed) {
            return false;
        }

        if (isset(self::fieldLabels()[$parsed['page']][$parsed['field']])) {
            return true;
        }

        $data = self::dataForPage($parsed['page']);

        return array_key_exists($parsed['field'], $data);
    }
}
