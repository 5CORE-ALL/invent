<?php

namespace App\Support\Marketplace;

use App\Models\BadgeDataHistory;
use App\Support\Badges\AllMarketplaceMasterBadgeCalculator;
use Carbon\Carbon;

/**
 * Daily history for the Yesterday / Today columns on /all-marketplace-master
 * (Y Orders, Y Views, Y CVR, Y Spend, T Orders, T Views, T CVR, T Spend).
 *
 * Rows go into badges_data_histories:
 *   - per channel  -> page_name "amm-channel:{snapshotKey}"
 *   - all channels -> page_name "all-marketplace-master"
 * Yesterday values are stored under the day they were measured, so the graph is a
 * true one-point-per-day series. Today values are stored under the Pacific capture
 * date; the last hourly run of the day is the day's final value.
 */
class AmmColumnHistory
{
    public const PAGE_PREFIX = 'amm-channel:';

    public const ALL_PAGE = 'all-marketplace-master';

    /** Chart metric keys that read from this history. */
    public const FIELDS = [
        'y_orders', 'y_views', 'y_cvr', 'y_ads_pct', 'y_spend', 't_orders', 't_views', 't_cvr', 't_ads_pct', 't_spend', 'p_cvr',
        // INV block: Inv@SP / Inv@LP $ per DIL band (all channels), one point per day.
        'inv_sp_zero', 'inv_sp_red', 'inv_sp_red1', 'inv_sp_red2', 'inv_sp_green', 'inv_sp_pink',
        'inv_lp_zero', 'inv_lp_red', 'inv_lp_red1', 'inv_lp_red2', 'inv_lp_green', 'inv_lp_pink',
        // Inv@Amz $ per DIL band (Sales by Dil Slab page).
        'inv_amz_zero', 'inv_amz_red', 'inv_amz_red1', 'inv_amz_red2', 'inv_amz_green', 'inv_amz_pink',
        // Inv@SP table extras per DIL band: SKUs, Inv units, % of total, Today / Y / L30 sales.
        'inv_cnt_zero', 'inv_cnt_red1', 'inv_cnt_red2', 'inv_cnt_green', 'inv_cnt_pink',
        'inv_units_zero', 'inv_units_red1', 'inv_units_red2', 'inv_units_green', 'inv_units_pink',
        'inv_pct_zero', 'inv_pct_red1', 'inv_pct_red2', 'inv_pct_green', 'inv_pct_pink',
        'inv_today_zero', 'inv_today_red1', 'inv_today_red2', 'inv_today_green', 'inv_today_pink',
        'inv_y_zero', 'inv_y_red1', 'inv_y_red2', 'inv_y_green', 'inv_y_pink',
        'inv_l30_zero', 'inv_l30_red1', 'inv_l30_red2', 'inv_l30_green', 'inv_l30_pink',
        // Y Sales / T Sales as a % of the band's Inv@SP $.
        'inv_ypct_zero', 'inv_ypct_red1', 'inv_ypct_red2', 'inv_ypct_green', 'inv_ypct_pink',
        'inv_tpct_zero', 'inv_tpct_red1', 'inv_tpct_red2', 'inv_tpct_green', 'inv_tpct_pink',
        // Selling SKU count, and yesterday / today net profit $ per DIL band.
        'inv_sell_zero', 'inv_sell_red1', 'inv_sell_red2', 'inv_sell_green', 'inv_sell_pink',
        'inv_ypft_zero', 'inv_ypft_red1', 'inv_ypft_red2', 'inv_ypft_green', 'inv_ypft_pink',
        'inv_tpft_zero', 'inv_tpft_red1', 'inv_tpft_red2', 'inv_tpft_green', 'inv_tpft_pink',
    ];

    /** True for FIELDS and the per-band margin % keys (inv_tgpft_zero, inv_pnroi_pink, ...). */
    public static function isField(string $metric): bool
    {
        return in_array($metric, self::FIELDS, true)
            || (bool) preg_match('/^inv_[typ](gpft|npft|groi|nroi)_(zero|red1|red2|green|pink)$/', $metric);
    }

    /**
     * Channels whose yesterday ad spend comes from a real per-day campaign report
     * (see YesterdayMarketplaceMetricsService: Amazon, eBay 1/2/3, Temu 1/2, Shopify).
     * Every other channel reports 0 spend there, which is "no source", not "no ads".
     *
     * Shopify / Shopify B2C one-day spend is the same /shopify-ads-master rollup the L30 Ads% uses
     * (Google Shopping + SERP + YouTube + Meta), via ShopifyAdsMasterController::dailyRolledUpSpend().
     */
    private const YESTERDAY_ADS_SOURCES = [
        'amazon', 'ebay', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree',
        'temu', 'temu2', 'shopify', 'shopifyb2c',
    ];

    public static function hasYesterdayAdsSource(string $channel): bool
    {
        $key = strtolower(str_replace([' ', '-', '&', '/'], '', trim($channel)));

        return in_array($key, self::YESTERDAY_ADS_SOURCES, true);
    }

    /**
     * True when the saved y_ad_spend is a trustworthy one-day figure for Y Ads% / T Ads%.
     */
    public static function yesterdayAdsMeasured(string $channel, mixed $ySpend, mixed $yDaySales): bool
    {
        if (! self::hasYesterdayAdsSource($channel) || $ySpend === null || $yDaySales === null) {
            return false;
        }
        $sales = (float) $yDaySales;
        $spend = (float) $ySpend;

        return $sales > 0 && $spend >= 0 && $spend <= $sales;
    }

    /**
     * Measured yesterday Ads% for a channel payload row, or null when the row has no trustworthy one.
     *
     * @param  array<string, mixed>  $row
     */
    public static function measuredAdsRate(array $row): ?float
    {
        if (empty($row['Y Ads Measured'])) {
            return null;
        }
        // Same basis as the Y Ads% column: real Y ad spend ÷ Y Sales (Y Day Sales only as a fallback).
        $sales = self::num($row['Y Sales'] ?? 0);
        if ($sales <= 0) {
            $sales = self::num($row['Y Day Sales'] ?? 0);
        }
        if ($sales <= 0) {
            return null;
        }

        return (self::num($row['Y Ad Spend'] ?? 0) / $sales) * 100;
    }

    /**
     * Real T Spend for a channel payload row (Amazon: today's SP + SB spend so far), or null when
     * the row has none. T Ads% = this ÷ Today Sales.
     *
     * @param  array<string, mixed>  $row
     */
    public static function measuredTodaySpend(array $row): ?float
    {
        if (empty($row['T Ads Measured'])) {
            return null;
        }
        $spend = self::num($row['T Ad Spend'] ?? 0);

        return $spend > 0 ? $spend : null;
    }

    /**
     * T Spend $ for an All Marketplace Master payload row. Same formula as
     * tSpendFromRow() on the page: Amazon live spend when measured, else Today Sales × ad rate.
     *
     * @param  array<string, mixed>  $row
     */
    public static function tSpendFromAmmRow(array $row): float
    {
        $sales = self::num($row['Today Sales'] ?? 0);
        if ($sales <= 0) {
            return 0.0;
        }
        $measured = self::measuredTodaySpend($row);
        if ($measured !== null) {
            return $measured;
        }
        $adsRate = self::measuredAdsRate($row) ?? self::num($row['Ads%'] ?? ($row['TACOS'] ?? 0));

        return $sales * $adsRate / 100;
    }

    /**
     * Y Spend $ for an All Marketplace Master payload row. Same formula as
     * ySpendFromRow() on the page: real one-day spend when measured, else Y Sales × Ads%.
     *
     * @param  array<string, mixed>  $row
     */
    public static function ySpendFromAmmRow(array $row): float
    {
        $ySales = self::num($row['Y Sales'] ?? 0);
        $daySales = self::num($row['Y Day Sales'] ?? 0);
        $sales = $ySales > 0 ? $ySales : $daySales;
        $measured = ! empty($row['Y Ads Measured']);
        $adSpend = self::num($row['Y Ad Spend'] ?? 0);
        if ($sales <= 0) {
            return $measured ? $adSpend : 0.0;
        }
        if ($measured && $daySales > 0) {
            return $adSpend;
        }
        $ads = self::num($row['Ads%'] ?? ($row['TACOS'] ?? 0));

        return $sales * $ads / 100;
    }

    /**
     * Save today's Inv@SP / Inv@LP $ per DIL band under the all-channels page so the INV band
     * dots open the same standard history graph as every other badge.
     *
     * @param  list<array<string, mixed>>  $slices  inventoryDilPiesFromMetrics() slices
     */
    public static function recordInvBands(array $slices, ?Carbon $day = null): void
    {
        $data = [];
        $yesterday = [];
        $totalSp = 0.0;
        foreach ($slices as $s) {
            $totalSp += (float) ($s['inv_at_sp'] ?? 0);
        }
        foreach ($slices as $s) {
            $key = (string) ($s['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $data['inv_sp_'.$key] = (float) ($s['inv_at_sp'] ?? 0);
            $data['inv_lp_'.$key] = (float) ($s['inv_at_lp'] ?? 0);
            if (array_key_exists('inv_at_amz', $s)) {
                $data['inv_amz_'.$key] = (float) $s['inv_at_amz'];
            }
            $data['inv_cnt_'.$key] = (float) ($s['count'] ?? 0);
            $data['inv_units_'.$key] = (float) ($s['units'] ?? 0);
            $data['inv_pct_'.$key] = $totalSp > 0
                ? round(((float) ($s['inv_at_sp'] ?? 0) / $totalSp) * 100, 2)
                : 0.0;
            // Sales are null when the order window could not be built: never save that as 0.
            $sp = (float) ($s['inv_at_sp'] ?? 0);
            if (isset($s['sales_today'])) {
                $data['inv_today_'.$key] = (float) $s['sales_today'];
                $data['inv_tpct_'.$key] = $sp > 0 ? round(((float) $s['sales_today'] / $sp) * 100, 4) : 0.0;
            }
            if (isset($s['sales_l30'])) {
                $data['inv_l30_'.$key] = (float) $s['sales_l30'];
            }
            if (isset($s['selling'])) {
                $data['inv_sell_'.$key] = (float) $s['selling'];
            }
            if (isset($s['pft_today'])) {
                $data['inv_tpft_'.$key] = (float) $s['pft_today'];
            }
            // Yesterday's sales and profit belong to yesterday's date, so the graph is one point per real day.
            if (isset($s['sales_y'])) {
                $yesterday['inv_y_'.$key] = (float) $s['sales_y'];
                $yesterday['inv_ypct_'.$key] = $sp > 0 ? round(((float) $s['sales_y'] / $sp) * 100, 4) : 0.0;
            }
            if (isset($s['pft_y'])) {
                $yesterday['inv_ypft_'.$key] = (float) $s['pft_y'];
            }
            foreach ((array) ($s['margins'] ?? []) as $m => $margin) {
                if (! isset($margin['pct'])) {
                    continue;
                }
                if (str_starts_with((string) $m, 'y')) {
                    $yesterday['inv_'.$m.'_'.$key] = (float) $margin['pct'];
                } else {
                    $data['inv_'.$m.'_'.$key] = (float) $margin['pct'];
                }
            }
        }
        if ($data !== []) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, $data, $day);
        }
        if ($yesterday !== []) {
            $base = $day ? $day->copy() : Carbon::now(BadgeDataHistory::TZ);
            BadgeDataHistory::recordPage(self::ALL_PAGE, $yesterday, $base->subDay());
        }
    }

    /**
     * One-time copy of the older cache-only band history (channel_master_inv_dil_hist)
     * into badges_data_histories so existing days are not lost from the graph.
     *
     * @param  array<string, array<string, mixed>>  $hist  date => ['red_sp' => ..., 'red_lp' => ...]
     */
    public static function backfillInvBandsFromCache(array $hist): void
    {
        foreach ($hist as $date => $row) {
            if (! is_array($row) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                continue;
            }
            $data = [];
            foreach (['zero', 'red', 'green', 'pink'] as $band) {
                if (isset($row[$band.'_sp'])) {
                    $data['inv_sp_'.$band] = (float) $row[$band.'_sp'];
                }
                if (isset($row[$band.'_lp'])) {
                    $data['inv_lp_'.$band] = (float) $row[$band.'_lp'];
                }
            }
            if ($data !== []) {
                BadgeDataHistory::recordPage(self::ALL_PAGE, $data, Carbon::parse((string) $date, BadgeDataHistory::TZ));
            }
        }
    }

    /**
     * True when the all-channels Y history has too few distinct days for a trend dot / graph.
     * channel:calculate-data uses this to backfill past days once, like the Sales history.
     */
    public static function yHistoryIsThin(int $minDays = 14): bool
    {
        try {
            $since = now(BadgeDataHistory::TZ)->subDays(30)->toDateString();
            foreach (['y_orders', 'y_views', 'y_spend'] as $field) {
                $days = BadgeDataHistory::query()
                    ->where('page_name', self::ALL_PAGE)
                    ->where('field', $field)
                    ->whereDate('snapshot_date', '>=', $since)
                    ->distinct()
                    ->count('snapshot_date');
                if ($days < $minDays) {
                    return true;
                }
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Re-record Y Orders / Y Views / Y CVR for the last $days Pacific days (ending $end,
     * default yesterday). Shared by channel:calculate-data and the standalone command.
     *
     * @param  null|callable(string): void  $progress
     * @return int values written
     */
    public static function backfillYesterday(int $days = 30, ?Carbon $end = null, ?callable $progress = null): int
    {
        $days = max(1, min(120, $days));
        $end = ($end ?: Carbon::now(BadgeDataHistory::TZ)->subDay())->copy()->startOfDay();
        $start = $end->copy()->subDays($days - 1);

        $channels = \App\Models\ChannelMaster::query()
            ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
            ->orderBy('id')
            ->pluck('channel')
            ->map(fn ($name) => AllMarketplaceMasterBadgeCalculator::snapshotKey((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $svc = app(\App\Services\Support\YesterdayMarketplaceMetricsService::class);
        $total = 0;

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $ymd = $day->toDateString();
            $rows = [];
            foreach ($channels as $key) {
                try {
                    $row = $svc->metricsForPacificDate($key, $ymd);
                } catch (\Throwable $e) {
                    report($e);
                    $row = null;
                }
                if ($row !== null) {
                    $rows[] = $row;
                }
            }

            $written = self::recordYesterday($rows, $day->copy());
            $total += $written;
            if ($progress) {
                $progress(sprintf('%s: %d channel row(s), %d value(s) saved', $ymd, count($rows), $written));
            }
        }

        return $total;
    }

    /**
     * Distinct saved days per Y field for the all-channels page (for the command's log line).
     *
     * @return array<string, int>
     */
    public static function yHistoryDayCounts(): array
    {
        $out = [];
        $since = now(BadgeDataHistory::TZ)->subDays(30)->toDateString();
        foreach (['y_orders', 'y_views', 'y_cvr', 'y_spend'] as $field) {
            try {
                $out[$field] = (int) BadgeDataHistory::query()
                    ->where('page_name', self::ALL_PAGE)
                    ->where('field', $field)
                    ->whereDate('snapshot_date', '>=', $since)
                    ->distinct()
                    ->count('snapshot_date');
            } catch (\Throwable $e) {
                $out[$field] = -1;
            }
        }

        return $out;
    }

    /**
     * Reverb Y Views used to be saved as raw impressions (÷1000 is what the page shows).
     * Drops those rows (and the All totals / CVR built from them) so they get re-recorded
     * scaled. Self-limiting: only fires while an unscaled Reverb value is still saved.
     */
    public static function purgeUnscaledReverbYHistory(): bool
    {
        try {
            $reverbPage = self::PAGE_PREFIX.'reverb';
            $unscaled = BadgeDataHistory::query()
                ->where('page_name', $reverbPage)
                ->where('field', 'y_views')
                ->where('value', '>', 100000)
                ->exists();
            if (! $unscaled) {
                return false;
            }

            BadgeDataHistory::query()
                ->where('page_name', $reverbPage)
                ->whereIn('field', ['y_views', 'y_cvr'])
                ->delete();
            BadgeDataHistory::query()
                ->where('page_name', self::ALL_PAGE)
                ->whereIn('field', ['y_views', 'y_cvr'])
                ->delete();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Amazon Y Views / Y CVR points that no settled SP-API day backs: older runs saved 0 or
     * copied the rolling amazon_datsheets.sessions_l1 total (the same number for days).
     * Deletes them so the chart only plots real daily values.
     *
     * @return list<string> Pacific dates whose Amazon points were removed (their all-channel
     *                      totals need re-saving)
     */
    public static function purgeUnbackedAmazonYViews(int $days = 45): array
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('channel_yesterday_views')) {
                return [];
            }
            $since = now(BadgeDataHistory::TZ)->subDays($days)->toDateString();
            $backed = \App\Models\ChannelYesterdayView::query()
                ->where('channel', 'amazon')
                ->where('views', '>', 0)
                ->whereDate('snapshot_date', '>=', $since)
                ->get(['snapshot_date'])
                ->map(fn ($r) => $r->snapshot_date instanceof \DateTimeInterface
                    ? $r->snapshot_date->format('Y-m-d')
                    : (string) $r->snapshot_date)
                ->all();

            $q = BadgeDataHistory::query()
                ->where('page_name', self::PAGE_PREFIX.'amazon')
                ->whereIn('field', ['y_views', 'y_cvr'])
                ->whereDate('snapshot_date', '>=', $since);
            if ($backed !== []) {
                $q->whereNotIn('snapshot_date', $backed);
            }

            $dates = (clone $q)->distinct()->pluck('snapshot_date')
                ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
                ->all();
            if ($dates !== []) {
                $q->delete();
            }

            return array_values($dates);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Remove every saved Y Views / Y CVR point for a channel that has no real one-day views
     * source (see YesterdayViewsService::NO_VIEW_CHANNELS). Self-limiting: once the rows are
     * gone there is nothing left to delete.
     *
     * @return list<string> Pacific dates removed (all-channel totals need re-saving)
     */
    public static function purgeChannelYViews(string $channelKey, int $days = 60): array
    {
        try {
            $since = now(BadgeDataHistory::TZ)->subDays($days)->toDateString();
            $q = BadgeDataHistory::query()
                ->where('page_name', self::PAGE_PREFIX.$channelKey)
                ->whereIn('field', ['y_views', 'y_cvr'])
                ->whereDate('snapshot_date', '>=', $since);

            $dates = (clone $q)->distinct()->pluck('snapshot_date')
                ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
                ->all();
            if ($dates !== []) {
                $q->delete();
            }

            return array_values($dates);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function pageFor(string $channelKey): string
    {
        return $channelKey === 'all' ? self::ALL_PAGE : self::PAGE_PREFIX.$channelKey;
    }

    /**
     * @param  list<array<string, mixed>>  $rows  YesterdayMarketplaceMetricsService::formatRow() rows
     */
    public static function recordYesterday(array $rows, Carbon $day): int
    {
        $written = 0;
        $totOrders = 0.0;
        $totViews = 0.0;
        $totViewQty = 0.0;
        $totRealViews = 0.0;
        $anyOrders = false;
        $anyViews = false;
        $totAdSpend = 0.0;
        $totAdSales = 0.0;
        $totYSpend = 0.0;
        $anyYSpend = false;

        foreach ($rows as $row) {
            $key = AllMarketplaceMasterBadgeCalculator::snapshotKey((string) ($row['channel'] ?? ''));
            if ($key === '') {
                continue;
            }

            $data = [];
            if (! empty($row['computed'])) {
                $data['y_orders'] = (float) ($row['orders'] ?? 0);
                $totOrders += $data['y_orders'];
                $anyOrders = true;
            }
            $views = $row['views'] ?? null;
            // Views carried from an older settled day (Amazon) belong to that day's history point.
            if (! empty($row['views_as_of'])) {
                $views = null;
            }
            // Channels with no real one-day views feed (TikTok, TikTok 2, Temu while its clicks pull is
            // stale, Wayfair, eBay 3) show L30 ÷ 30 in the Y Views cell. Save that same number under
            // yesterday so the graph's newest point equals the cell instead of the graph freezing on
            // the last day a real figure existed. (Reverb estimates are never saved: it has its own
            // real page-view series.) Per-channel Y CVR uses the same views the cell shows, including
            // that daily average, so the Temu Y CVR chart is not left with only today's live point.
            // The all-channel Y CVR total still uses real one-day views only.
            $isEstimate = ! empty($row['views_estimate']);
            if ($isEstimate && $key === 'reverb') {
                $views = null;
            }
            // 0 / negative = no traffic data for that day, never a real one-day figure.
            if ($views !== null && $views !== '' && (float) $views > 0) {
                $data['y_views'] = (float) $views;
                $totViews += (float) $views;
                $anyViews = true;
                $data['y_cvr'] = round(((float) ($row['qty'] ?? 0) / (float) $views) * 100, 4);
                if (! $isEstimate) {
                    $totRealViews += (float) $views;
                    $totViewQty += (float) ($row['qty'] ?? 0);
                }
            }

            // Y Ads% = yesterday ad spend ÷ yesterday sales (only for channels with yesterday sales).
            // Same basis as the page's Y Day Sales; channels without a real daily ad source are skipped.
            $ySales = (float) (($row['pft_sales'] ?? 0) > 0 ? $row['pft_sales'] : ($row['sales'] ?? 0));
            $ySpend = (float) ($row['ad_spend'] ?? 0);
            if (! empty($row['computed'])
                && empty($row['ad_unmeasured'])
                && self::yesterdayAdsMeasured((string) ($row['channel'] ?? ''), $ySpend, $ySales)) {
                $data['y_ads_pct'] = round(($ySpend / $ySales) * 100, 4);
                $totAdSpend += $ySpend;
                $totAdSales += $ySales;
            }

            // Y Spend $: real one-day campaign spend for channels with a daily ad report.
            // Estimated channels (Y Sales × L30 Ads%) are filled from the live page payload
            // by recordYesterdaySpendFromAmm() so the graph matches the Y Spend column.
            if (! empty($row['computed'])
                && empty($row['ad_unmeasured'])
                && self::hasYesterdayAdsSource((string) ($row['channel'] ?? ''))
                && $ySpend >= 0
                && ($ySales > 0 || $ySpend > 0)) {
                $data['y_spend'] = round($ySpend, 2);
                $totYSpend += $ySpend;
                $anyYSpend = true;
            }

            if ($data !== []) {
                BadgeDataHistory::recordPage(self::PAGE_PREFIX.$key, $data, $day);
                $written += count($data);
            }
        }

        $all = [];
        if ($totAdSales > 0) {
            $all['y_ads_pct'] = round(($totAdSpend / $totAdSales) * 100, 4);
        }
        if ($anyYSpend) {
            $all['y_spend'] = round($totYSpend, 2);
        }
        if ($anyOrders) {
            $all['y_orders'] = $totOrders;
        }
        if ($anyViews) {
            $all['y_views'] = $totViews;
            if ($totRealViews > 0) {
                $all['y_cvr'] = round(($totViewQty / $totRealViews) * 100, 4);
            }
        }
        if ($all !== []) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, $all, $day);
            $written += count($all);
        }

        // The all-channels Y Views point must equal the sum of the channel points saved for that
        // day. Saving it from only the rows of one run left it short whenever a channel's value
        // arrived or was corrected later (Amazon settles ~3 days late, Temu / eBay refills).
        if ($anyViews && self::reconcileAllYViews($day)) {
            $written++;
        }

        return $written;
    }

    /**
     * Save Y Spend from the live All Marketplace Master payload under yesterday's Pacific date.
     * Uses the same per-channel formula as the Y Spend column, including estimated channels.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function recordYesterdaySpendFromAmm(array $rows, Carbon $day): int
    {
        $written = 0;
        $tot = 0.0;
        $any = false;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = (string) ($row['Channel '] ?? $row['Channel'] ?? '');
            $key = AllMarketplaceMasterBadgeCalculator::snapshotKey($name);
            if ($key === '') {
                continue;
            }
            $spend = self::ySpendFromAmmRow($row);
            $ySales = self::num($row['Y Sales'] ?? 0);
            if ($spend <= 0 && $ySales <= 0) {
                continue;
            }
            BadgeDataHistory::recordPage(self::PAGE_PREFIX.$key, ['y_spend' => round($spend, 2)], $day);
            $written++;
            $tot += $spend;
            $any = true;
        }

        if ($any) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, ['y_spend' => round($tot, 2)], $day);
            $written++;
        }

        return $written;
    }

    /**
     * Rewrite the all-channels Y Views point for a Pacific day as the sum of the saved
     * per-channel Y Views points of the active channels.
     *
     * @return bool true when the all-channels point was written
     */
    public static function reconcileAllYViews(Carbon $day): bool
    {
        try {
            $pages = \App\Models\ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->pluck('channel')
                ->map(fn ($name) => self::PAGE_PREFIX.AllMarketplaceMasterBadgeCalculator::snapshotKey((string) $name))
                ->filter(fn ($page) => $page !== self::PAGE_PREFIX)
                ->unique()
                ->values()
                ->all();
            if ($pages === []) {
                return false;
            }

            $sum = (float) BadgeDataHistory::query()
                ->whereIn('page_name', $pages)
                ->where('field', 'y_views')
                ->whereDate('snapshot_date', $day->toDateString())
                ->where('value', '>', 0)
                ->sum('value');
            if ($sum <= 0) {
                return false;
            }

            BadgeDataHistory::recordPage(self::ALL_PAGE, ['y_views' => $sum], $day);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Remove saved Y Views / Y CVR points that no longer mean anything:
     *  - a value of 0 (no traffic data was pulled that day) for any channel;
     *  - Y Views spikes on the channels that fall back to an L30 ÷ 30 estimate (Temu, Temu 2, TikTok,
     *    TikTok 2): a point above 5× the channel's own median is a bad daily-delta glitch
     *    (Temu saved 15,195 against ~1,200 either side), not traffic.
     *
     * @return list<string> Pacific dates changed (their all-channel totals need re-saving)
     */
    public static function purgeUnbackedYViews(int $days = 45): array
    {
        try {
            $since = now(BadgeDataHistory::TZ)->subDays($days)->toDateString();
            $dates = [];

            $zero = BadgeDataHistory::query()
                ->where('page_name', 'like', self::PAGE_PREFIX.'%')
                ->whereIn('field', ['y_views', 'y_cvr'])
                ->whereDate('snapshot_date', '>=', $since)
                ->where('value', '<=', 0);
            $dates = array_merge($dates, self::distinctDates($zero));
            $zero->delete();

            foreach (['temu', 'temu2', 'tiktok', 'tiktokshop', 'tiktok2', 'tiktokshop2'] as $channel) {
                $page = self::PAGE_PREFIX.$channel;
                $values = BadgeDataHistory::query()
                    ->where('page_name', $page)
                    ->where('field', 'y_views')
                    ->whereDate('snapshot_date', '>=', $since)
                    ->where('value', '>', 0)
                    ->pluck('value')
                    ->map(fn ($v) => (float) $v)
                    ->sort()
                    ->values()
                    ->all();
                if (count($values) < 8) {
                    continue;
                }
                $median = $values[(int) floor((count($values) - 1) / 2)];
                $bad = self::distinctDates(BadgeDataHistory::query()
                    ->where('page_name', $page)
                    ->where('field', 'y_views')
                    ->whereDate('snapshot_date', '>=', $since)
                    ->where('value', '>', $median * 5));
                if ($bad === []) {
                    continue;
                }
                BadgeDataHistory::query()
                    ->where('page_name', $page)
                    ->whereIn('field', ['y_views', 'y_cvr'])
                    ->whereIn('snapshot_date', $bad)
                    ->delete();
                $dates = array_merge($dates, $bad);
            }

            return array_values(array_unique($dates));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<BadgeDataHistory>  $q
     * @return list<string>
     */
    private static function distinctDates($q): array
    {
        return (clone $q)->distinct()->pluck('snapshot_date')
            ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
            ->all();
    }

    /**
     * Today columns — same pace formulas as todayPartsFromRow() / tCvrPartsFromRow() on the page.
     *
     * @param  list<array<string, mixed>>  $rows  channel payload rows (getAllMarketplaceMasterChannelPayload()['data'])
     */
    public static function recordToday(array $rows): int
    {
        $written = 0;
        $totViews = 0.0;
        $totUnits = 0.0;
        $totTSpend = 0.0;
        $anyTSpend = false;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = (string) ($row['Channel '] ?? $row['Channel'] ?? '');
            $key = AllMarketplaceMasterBadgeCalculator::snapshotKey($name);
            if ($key === '') {
                continue;
            }

            $sales = self::num($row['Today Sales'] ?? 0);
            $l30 = self::num($row['L30 Sales'] ?? 0);
            $views = self::num($row['Total Views'] ?? 0);
            $l30Orders = self::num($row['L30 Orders'] ?? 0);
            $ratio = ($sales > 0 && $l30 > 0) ? $sales / $l30 : 0.0;

            $data = [
                't_orders' => ($ratio > 0 && $l30Orders > 0) ? $l30Orders * $ratio : 0.0,
                't_views' => ($ratio > 0 && $views > 0) ? $views * $ratio : 0.0,
            ];

            // Today Ads% = the channel's Ads% applied to today's sales (same as todayPartsFromRow()).
            if ($sales > 0) {
                // Rate = latest measured day's Ads% where the channel has a real daily ad source
                // (ad platforms do not report today live); otherwise the channel's L30 Ads%.
                // Amazon: real T Spend ÷ Today Sales when today's spend has been pulled.
                $tSpend = self::measuredTodaySpend($row);
                $adsRaw = $tSpend !== null
                    ? ($tSpend / $sales) * 100
                    : (self::measuredAdsRate($row) ?? self::num($row['Ads%'] ?? ($row['TACOS'] ?? 0)));
                $data['t_ads_pct'] = round((float) $adsRaw, 4);
                $spendAmt = self::tSpendFromAmmRow($row);
                $data['t_spend'] = round($spendAmt, 2);
                $totTSpend += $spendAmt;
                $anyTSpend = true;
            }

            if ($ratio > 0 && $views > 0) {
                $tViews = $views * $ratio;
                // Today CVR = T Orders ÷ T Views; fall back to listing CVR when the channel has no orders.
                $tUnits = $l30Orders > 0
                    ? $l30Orders * $ratio
                    : (($cvr = self::listingCvr($key, $row, $views)) !== null ? $tViews * $cvr / 100 : null);
                if ($tUnits !== null) {
                    $data['t_cvr'] = round(($tUnits / $tViews) * 100, 4);
                    $totViews += $tViews;
                    $totUnits += $tUnits;
                }
            }

            BadgeDataHistory::recordPage(self::PAGE_PREFIX.$key, $data);
            $written += count($data);
        }

        if ($totViews > 0) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, ['t_cvr' => round(($totUnits / $totViews) * 100, 4)]);
            $written++;
        }
        if ($anyTSpend) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, ['t_spend' => round($totTSpend, 2)]);
            $written++;
        }

        // Projected CVR badge (all channels).
        $pCvr = self::projectedCvr($rows);
        if ($pCvr !== null) {
            BadgeDataHistory::recordPage(self::ALL_PAGE, ['p_cvr' => round($pCvr, 4)]);
            $written++;
        }

        return $written;
    }

    /**
     * Projected CVR = Σ P Orders ÷ Σ P Views across channels. Mirrors pCvrPartsFromRow() in
     * all-marketplace-master.blade.php: both are paced by P-Sales ÷ L30 Sales (P-Sales = L7 ÷ 7 × 30).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function projectedCvr(array $rows): ?float
    {
        $totViews = 0.0;
        $totUnits = 0.0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = AllMarketplaceMasterBadgeCalculator::snapshotKey((string) ($row['Channel '] ?? $row['Channel'] ?? ''));
            if ($key === '') {
                continue;
            }
            $pSales = (array_key_exists('P-Sales', $row) && $row['P-Sales'] !== null && $row['P-Sales'] !== '')
                ? self::num($row['P-Sales'])
                : (self::num($row['L7 Sales'] ?? 0) / 7) * 30;
            $l30 = self::num($row['L30 Sales'] ?? 0);
            $views = self::num($row['Total Views'] ?? 0);
            if ($pSales <= 0 || $l30 <= 0 || $views <= 0) {
                continue;
            }
            $ratio = $pSales / $l30;
            $pViews = $views * $ratio;
            $l30Orders = self::num($row['L30 Orders'] ?? 0);
            if ($l30Orders > 0) {
                $pUnits = $l30Orders * $ratio;
            } else {
                $cvr = self::listingCvr($key, $row, $views);
                if ($cvr === null) {
                    continue;
                }
                $pUnits = $pViews * $cvr / 100;
            }
            $totViews += $pViews;
            $totUnits += $pUnits;
        }

        return $totViews > 0 ? ($totUnits / $totViews) * 100 : null;
    }

    /**
     * Mirrors listingCvrFromRow() in all-marketplace-master.blade.php.
     *
     * @param  array<string, mixed>  $row
     */
    private static function listingCvr(string $key, array $row, float $views): ?float
    {
        if ($key === 'amazon' || $key === 'reverb') {
            $units = self::num($row['Qty'] ?? 0) ?: self::num($row['L30 Orders'] ?? 0);

            return ($units / $views) * 100;
        }
        if (array_key_exists('CVR', $row) && $row['CVR'] !== null && $row['CVR'] !== '') {
            return self::num($row['CVR']);
        }

        return (self::num($row['Qty'] ?? 0) / $views) * 100;
    }

    private static function num(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $cleaned = preg_replace('/[^0-9.-]/', '', (string) $value);

        return ($cleaned === '' || $cleaned === '-') ? 0.0 : (float) $cleaned;
    }
}
