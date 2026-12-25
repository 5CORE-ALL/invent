<?php

namespace App\Services\Support;

use App\Models\ChannelYesterdayView;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 1-day Pacific listing views for Yesterday CVR.
 * CVR = yesterday qty ÷ yesterday views × 100.
 * Does not use L30 sessions / product_clicks.
 */
class YesterdayViewsService
{
    private const TZ = 'America/Los_Angeles';

    /** Amazon traffic is only complete about this many Pacific days after the day ends. */
    public const AMAZON_SETTLE_DAYS = 3;

    /** SP-API createReport is throttled (~1/min), so cap Amazon reports per run. */
    public const AMAZON_MAX_REPORTS = 4;

    /**
     * Channels with no listing-views source. Their Y Views / T Views / CVR must stay
     * blank — Doba's sheet `views` column is not real traffic (Total Views is 0 on
     * /all-marketplace-master), and dividing it by 30 invented a Y Views number.
     *
     * Reverb: its "views" are bump-ad impressions for a rolling window. The Reverb bump
     * API ignores start/end dates and the daily snapshots rise and fall (and are sometimes
     * half-captured), so there is no real one-day figure. L30 ÷ 30 showed the same ~909
     * every day.
     */
    public const NO_VIEW_CHANNELS = ['doba', 'reverb'];

    public static function hasViewSource(string $key): bool
    {
        return ! in_array($key, self::NO_VIEW_CHANNELS, true);
    }

    /**
     * Channel keys whose value from the last viewsByChannel() call is an average / estimate
     * (L7 ÷ 7, L30 ÷ 30, or sheet clicks ÷ 30) rather than a real one-day figure.
     *
     * @var array<string, true>
     */
    private array $estimatedKeys = [];

    /**
     * @return list<string> channel keys with estimated (not real one-day) views
     */
    public function estimatedViewChannelKeys(): array
    {
        return array_keys($this->estimatedKeys);
    }

    /**
     * Reverb has no one-day views source, so the Y Views cell shows its L30 impressions
     * ÷ 30 as a clearly marked daily average (never saved to history, never used for CVR).
     * Raw impressions: the metrics service applies the same ÷1000 scale the page uses.
     */
    /**
     * Real Reverb one-day views for a Pacific day: the change in each SKU's lifetime listing
     * page-view counter (reverb_listing_page_views, saved by reverb:fetch on every run)
     * between the end of the previous day and the end of $ymd. Only SKUs present on both days
     * count. Returns null when either day is missing or the later scan was partial.
     */
    public function reverbPageViewsForDate(string $ymd): ?int
    {
        if (! Schema::hasTable('reverb_listing_page_views')) {
            return null;
        }
        $prev = Carbon::parse($ymd, self::TZ)->subDay()->toDateString();

        $cur = DB::table('reverb_listing_page_views')->where('record_date', $ymd)->pluck('page_views', 'sku');
        $old = DB::table('reverb_listing_page_views')->where('record_date', $prev)->pluck('page_views', 'sku');
        if ($cur->isEmpty() || $old->isEmpty() || $cur->count() < $old->count() * 0.9) {
            return null;
        }

        $sum = 0;
        foreach ($cur as $sku => $views) {
            if (isset($old[$sku])) {
                $sum += max(0, (int) $views - (int) $old[$sku]);
            }
        }

        return $sum;
    }

    /**
     * Reverb daily average for one saved day: that day's reverb_sku_daily_data snapshot
     * (rolling L30 impressions, summed over SKUs) ÷ 30. Half-captured snapshot days (total
     * far below the neighbouring days) return null instead of a wrong number.
     * Raw impressions: the metrics service applies the ÷1000 page scale.
     */
    public function reverbDailyAverageForDate(string $ymd): ?int
    {
        if (! Schema::hasTable('reverb_sku_daily_data')) {
            return null;
        }
        $day = Carbon::parse($ymd, self::TZ);
        $rows = DB::table('reverb_sku_daily_data')
            ->whereBetween('record_date', [$day->copy()->subDays(7)->toDateString(), $day->copy()->addDays(7)->toDateString()])
            ->selectRaw("record_date, SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(daily_data, '$.views')) AS UNSIGNED)) AS v")
            ->groupBy('record_date')
            ->get();

        $sums = [];
        foreach ($rows as $r) {
            $sums[substr((string) $r->record_date, 0, 10)] = (float) $r->v;
        }
        $mine = $sums[$ymd] ?? 0.0;
        if ($mine <= 0) {
            return null;
        }
        $vals = array_values(array_filter($sums, fn ($v) => $v > 0));
        sort($vals);
        $median = $vals[(int) floor((count($vals) - 1) / 2)] ?? $mine;
        if ($mine < $median * 0.8) {
            return null;
        }

        return (int) round($mine / 30);
    }

    public function reverbL30DailyAverage(): ?int
    {
        if (! Schema::hasTable('reverb_products') || ! Schema::hasColumn('reverb_products', 'views')) {
            return null;
        }
        $l30 = (int) DB::table('reverb_products')->sum('views');

        return $l30 > 0 ? (int) round($l30 / 30) : null;
    }

    /**
     * @param  array<string, int>  $map
     * @return array<string, int>
     */
    private function withoutNoViewChannels(array $map): array
    {
        return array_diff_key($map, array_flip(self::NO_VIEW_CHANNELS));
    }

    /**
     * @return array<string, int> canonical channel key => yesterday views
     */
    public function viewsByChannel(?string $date = null): array
    {
        return $this->withoutNoViewChannels($this->collectViewsByChannel($date));
    }

    /**
     * @return array<string, int>
     */
    private function collectViewsByChannel(?string $date = null): array
    {
        $date = $date ?: Carbon::yesterday(self::TZ)->toDateString();
        $this->estimatedKeys = [];
        $map = $this->sumStoredMarketplaceL1();

        // Amazon only has a real value for a day once SP-API traffic has settled (see
        // collectAmazonSettled). amazon_datsheets.sessions_l1 is a rolling column that
        // holds whichever day was fetched last, so using it here made Y Views repeat the
        // same number for days. Amazon comes from channel_yesterday_views only.
        unset($map['amazon']);

        if (Schema::hasTable('channel_yesterday_views')) {
            foreach (ChannelYesterdayView::query()->whereDate('snapshot_date', $date)->get() as $row) {
                $key = $this->key((string) $row->channel);
                $stored = (int) $row->views;
                if ($stored > 0) {
                    $map[$key] = $stored;
                    // A dated, saved value is a real one-day figure.
                    unset($this->estimatedKeys[$key]);
                }
            }
        }

        foreach (['shopify' => fn () => $this->shopifyViews($date), 'ebay' => fn () => $this->ebayViews('ebay_sku_daily_data', $date), 'ebay2' => fn () => $this->ebayViews('ebay2_sku_daily_data', $date)] as $channel => $fn) {
            // An L7 ÷ 7 / L30 ÷ 30 average must not block the real one-day figure.
            if (($map[$channel] ?? 0) > 0 && ! isset($this->estimatedKeys[$channel])) {
                continue;
            }
            try {
                $views = $fn();
            } catch (\Throwable $e) {
                Log::warning("Yesterday views live fill failed for {$channel}: ".$e->getMessage());
                continue;
            }
            if ($views === null || $views <= 0) {
                continue;
            }
            $this->store($channel, $date, $views, $channel === 'shopify' ? 'shopifyql' : 'sku_daily_delta');
            $map[$channel] = $views;
            unset($this->estimatedKeys[$channel]);
        }

        $this->applyTemuSheetViews($map, $date);

        return $map;
    }

    /**
     * Seller Center view sheets are the Temu listing-views source.
     * A dated daily export for $date is a real one-day figure. Weekly exports
     * (dates ~7 days apart) are not. A metrics L1 that is a tiny fraction of the
     * sheet daily average is a partial delta (Temu 2 saved 2 against ~450) and
     * must not be treated as real traffic.
     *
     * @param  array<string, int>  $map
     */
    private function applyTemuSheetViews(array &$map, string $date): void
    {
        foreach (self::TEMU_SHEET_TABLES as $channel => $table) {
            $daily = $this->temuSheetDailyViews($table, $date);
            if ($daily !== null && $daily > 0) {
                $map[$channel] = $daily;
                unset($this->estimatedKeys[$channel]);
                $this->store($channel, $date, $daily, 'sheet_daily');
                continue;
            }

            $avg = $this->temuSheetDailyAverage($table);
            if ($avg === null || $avg <= 0) {
                continue;
            }

            $current = (int) ($map[$channel] ?? 0);
            $isEstimate = isset($this->estimatedKeys[$channel]);
            if ($current <= 0 || $isEstimate || self::temuL1LooksPartial($current, $avg)) {
                $map[$channel] = $avg;
                $this->estimatedKeys[$channel] = true;
            }
        }
    }

    /** @var array<string, string> */
    public const TEMU_SHEET_TABLES = [
        'temu' => 'temu_view_data',
        'temu2' => 'temu2_view_data',
        'temu3' => 'temu3_view_data',
    ];

    /**
     * One Pacific day's product clicks from a Temu view sheet, or null when that
     * date is missing or the sheet is weekly rather than daily.
     */
    public function temuSheetDailyViews(string $table, string $date): ?int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'product_clicks') || ! Schema::hasColumn($table, 'date')) {
            return null;
        }

        $dates = DB::table($table)
            ->whereNotNull('date')
            ->distinct()
            ->orderBy('date')
            ->pluck('date')
            ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! self::temuSheetDatesAreDaily($dates)) {
            return null;
        }

        $clicks = (int) DB::table($table)->whereDate('date', $date)->sum('product_clicks');

        return $clicks > 0 ? $clicks : null;
    }

    public function temuSheetDailyAverage(string $table): ?int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'product_clicks')) {
            return null;
        }
        $clicks = (int) DB::table($table)->sum('product_clicks');
        $avg = (int) round($clicks / 30);

        return $avg > 0 ? $avg : null;
    }

    /**
     * @param  list<string>  $dates  distinct sheet dates, any order
     */
    public static function temuSheetDatesAreDaily(array $dates): bool
    {
        $dates = array_values(array_unique(array_filter($dates)));
        sort($dates);
        if (count($dates) < 3) {
            return false;
        }
        $gaps = [];
        for ($i = 1; $i < count($dates); $i++) {
            $gaps[] = (int) Carbon::parse($dates[$i - 1])->diffInDays(Carbon::parse($dates[$i]));
        }
        sort($gaps);
        $median = $gaps[(int) floor((count($gaps) - 1) / 2)] ?? 0;

        return $median > 0 && $median <= 2;
    }

    public static function temuL1LooksPartial(int $l1, int $sheetDailyAvg): bool
    {
        return $sheetDailyAvg >= 50 && $l1 > 0 && $l1 < (int) round($sheetDailyAvg * 0.2);
    }

    /**
     * L7 listing views for the 7-day dashboard (same marketplace columns as L1, L7 field).
     *
     * @return array<string, int>
     */
    public function viewsByChannelL7(): array
    {
        $sources = [
            'amazon' => ['amazon_datsheets', 'sessions_l7'],
            'ebay' => ['ebay_metrics', 'l7_views'],
            'ebay2' => ['ebay_2_metrics', 'l7_views'],
            'ebay3' => ['ebay_3_metrics', 'l7_views'],
            'shopify' => ['shopify_skus', 'views_l7'],
            'temu' => ['temu_metrics', 'product_clicks_l7'],
            'temu2' => ['temu2_metrics', 'product_clicks_l7'],
            'walmart' => ['walmart_pricing_sales', 'page_views_l7'],
            'wayfair' => ['wayfair_product_sheets', 'views_l7'],
            'reverb' => ['reverb_products', 'views_l7'],
            'tiktok' => ['tiktok_products', 'views_l7'],
            'tiktok2' => ['tiktok_products_two', 'views_l7'],
            'faire' => ['faire_products_sheets', 'views_l7'],
            'shein' => ['shein_metrics', 'views_l7'],
        ];

        $map = [];
        foreach ($sources as $channel => [$table, $l7Col]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $l7Col)) {
                continue;
            }
            $l7 = (int) DB::table($table)->sum($l7Col);
            if ($l7 > 0) {
                $map[$channel] = $l7;
            }
        }

        return $map;
    }

    /**
     * Sum L1 columns on marketplace tables. If L1 is still 0, use L7 ÷ 7
     * (eBay l7_views and Amazon sessions_l7 are already filled by the APIs).
     *
     * @return array<string, int>
     */
    private function sumStoredMarketplaceL1(): array
    {
        $sources = [
            'amazon' => ['amazon_datsheets', 'sessions_l1', 'sessions_l7'],
            'ebay' => ['ebay_metrics', 'l1_views', 'l7_views'],
            'ebay2' => ['ebay_2_metrics', 'l1_views', 'l7_views'],
            'ebay3' => ['ebay_3_metrics', 'l1_views', 'l7_views'],
            'shopify' => ['shopify_skus', 'views_l1', 'views_l7'],
            'temu' => ['temu_metrics', 'product_clicks_l1', 'product_clicks_l7'],
            'temu2' => ['temu2_metrics', 'product_clicks_l1', 'product_clicks_l7'],
            'walmart' => ['walmart_pricing_sales', 'page_views_l1', 'page_views_l7'],
            'wayfair' => ['wayfair_product_sheets', 'views_l1', 'views_l7'],
            'reverb' => ['reverb_products', 'views_l1', 'views_l7'],
            'tiktok' => ['tiktok_products', 'views_l1', 'views_l7'],
            'tiktok2' => ['tiktok_products_two', 'views_l1', 'views_l7'],
            'faire' => ['faire_products_sheets', 'views_l1', 'views_l7'],
            'shein' => ['shein_metrics', 'views_l1', 'views_l7'],
        ];

        $map = [];
        foreach ($sources as $channel => [$table, $l1Col, $l7Col]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $l1 = 0;
            if (Schema::hasColumn($table, $l1Col)) {
                $l1 = (int) DB::table($table)->sum($l1Col);
            }
            $estimated = false;
            if ($l1 <= 0 && Schema::hasColumn($table, $l7Col)) {
                $l7 = (int) DB::table($table)->sum($l7Col);
                $l1 = (int) round($l7 / 7);
                $estimated = $l1 > 0;
            }
            if ($l1 <= 0) {
                foreach (['product_clicks_l30', 'product_clicks', 'views'] as $l30Col) {
                    if (! Schema::hasColumn($table, $l30Col)) {
                        continue;
                    }
                    $l30 = (int) DB::table($table)->sum($l30Col);
                    if ($l30 > 0) {
                        $l1 = (int) round($l30 / 30);
                        $estimated = true;
                        break;
                    }
                }
            }
            if ($l1 > 0) {
                $map[$channel] = $l1;
                if ($estimated) {
                    $this->estimatedKeys[$channel] = true;
                }
            }
        }

        // Temu / Temu 2 L30 pages use sheet product_clicks, not the thinner metrics L30.
        // Sheet clicks ÷ 30 is only an average, so it fills a gap or replaces another estimate
        // (the metrics L30 ÷ 30 is a different, much larger clicks number: it made the Temu cell jump
        // from 873 to 5,710) but never replaces a real L1 figure.
        if (Schema::hasTable('temu_view_data') && Schema::hasColumn('temu_view_data', 'product_clicks')) {
            $clicks = (int) DB::table('temu_view_data')->sum('product_clicks');
            $est = (int) round($clicks / 30);
            if ($est > 0 && (! isset($map['temu']) || isset($this->estimatedKeys['temu']))) {
                $map['temu'] = $est;
                $this->estimatedKeys['temu'] = true;
            }
        }
        if (Schema::hasTable('temu2_view_data') && Schema::hasColumn('temu2_view_data', 'product_clicks')) {
            $clicks = (int) DB::table('temu2_view_data')->sum('product_clicks');
            $est = (int) round($clicks / 30);
            if ($est > 0 && (! isset($map['temu2']) || isset($this->estimatedKeys['temu2']))) {
                $map['temu2'] = $est;
                $this->estimatedKeys['temu2'] = true;
            }
        }
        if (Schema::hasTable('temu3_view_data') && Schema::hasColumn('temu3_view_data', 'product_clicks')) {
            $clicks = (int) DB::table('temu3_view_data')->sum('product_clicks');
            $est = (int) round($clicks / 30);
            if ($est > 0 && (! isset($map['temu3']) || isset($this->estimatedKeys['temu3']))) {
                $map['temu3'] = $est;
                $this->estimatedKeys['temu3'] = true;
            }
        }
        // AliExpress listing views are an L30 snapshot (no L1 column).
        if (Schema::hasTable('aliexpress_metric') && Schema::hasColumn('aliexpress_metric', 'views')) {
            $views = (int) DB::table('aliexpress_metric')->sum('views');
            $est = (int) round($views / 30);
            if ($est > 0 && (! isset($map['aliexpress']) || isset($this->estimatedKeys['aliexpress']))) {
                $map['aliexpress'] = $est;
                $this->estimatedKeys['aliexpress'] = true;
            }
        }
        // Walmart listing-quality sheet is L30 page views when the pricing L1 pull is empty.
        if ((! isset($map['walmart']) || isset($this->estimatedKeys['walmart']))
            && Schema::hasTable('walmart_listing_views_data')
            && Schema::hasColumn('walmart_listing_views_data', 'page_views')) {
            $views = (int) DB::table('walmart_listing_views_data')->sum('page_views');
            $est = (int) round($views / 30);
            if ($est > 0) {
                $map['walmart'] = $est;
                $this->estimatedKeys['walmart'] = true;
            }
        }
        // Newegg listing sheet is L30 page views (Sessions fallback), same as /newegg-pricing-view.
        if (Schema::hasTable('newegg_listing_views')) {
            $views = (int) (DB::table('newegg_listing_views')
                ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(page_views, 0) > 0 THEN page_views ELSE COALESCE(sessions, 0) END), 0) as v')
                ->value('v') ?? 0);
            $est = (int) round($views / 30);
            if ($est > 0 && (! isset($map['newegg']) || isset($this->estimatedKeys['newegg']))) {
                $map['newegg'] = $est;
                $this->estimatedKeys['newegg'] = true;
            }
        }

        return $map;
    }

    /**
     * Pull from APIs / daily snapshots and persist.
     *
     * @return array<string, array{views: int, source: string}>
     */
    public function collect(?string $date = null, bool $includeAmazon = true, int $amazonBackfillDays = 3, bool $onlyAmazon = false): array
    {
        $date = $date ?: Carbon::yesterday(self::TZ)->toDateString();
        $out = [];

        if (! $onlyAmazon) {
            try {
                $windows = app(MarketplaceViewWindowStore::class)->storeAll($date, $this, false);
                foreach ($windows as $channel => $row) {
                    $out[$channel] = [
                        'views' => (int) $row['l1'],
                        'l7_views' => (int) $row['l7'],
                        'source' => $row['source'],
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Marketplace L1/L7 view store failed: '.$e->getMessage());
            }
        }

        if ($includeAmazon) {
            try {
                $days = $this->collectAmazonSettled($date, $amazonBackfillDays, $onlyAmazon ? $amazonBackfillDays + 3 : self::AMAZON_MAX_REPORTS);
                if ($days !== []) {
                    krsort($days);
                    $out['amazon'] = [
                        'views' => (int) reset($days),
                        'l7_views' => 0,
                        'source' => 'sp_api_settled '.implode(', ', array_map(
                            fn ($d, $v) => $d.'='.number_format($v),
                            array_keys($days),
                            $days
                        )),
                    ];
                }
                $this->rebuildAmazonYHistory(array_keys($days));
            } catch (\Throwable $e) {
                Log::warning('Amazon settled views collect failed: '.$e->getMessage());
            }
        }

        return $out;
    }

    /**
     * Amazon's Sales & Traffic report returns no (or partial) sessions for a day that just
     * ended: at 06:00 PT the previous day came back with 74 ASINs / 0 sessions, two days
     * back was still partial, and three days back was complete. Storing "yesterday" at that
     * time produced 0 (and Y Views then fell back to a stale rolling column). So only days
     * that have settled are stored, one per run, plus a re-fetch of an older day to replace
     * any early value and a few retries for days that were missed.
     *
     * @return array<string, int> Pacific date => sessions stored this run
     */
    public function collectAmazonSettled(string $yesterday, int $backfillDays = 3, int $maxReports = self::AMAZON_MAX_REPORTS): array
    {
        $newest = Carbon::parse($yesterday, self::TZ)->subDays(self::AMAZON_SETTLE_DAYS - 1);
        $newestYmd = $newest->toDateString();
        $stored = $this->storedAmazonViews($newest->copy()->subDays($backfillDays + 3)->toDateString());

        $targets = [];
        if (($stored[$newestYmd] ?? 0) <= 0) {
            $targets[] = $newestYmd;
        }
        // Final value: re-fetch a day that has had two more days to fill in.
        $targets[] = $newest->copy()->subDays(2)->toDateString();
        for ($i = 1; $i <= $backfillDays; $i++) {
            $d = $newest->copy()->subDays($i)->toDateString();
            if (($stored[$d] ?? 0) <= 0) {
                $targets[] = $d;
            }
        }
        $targets = array_slice(array_values(array_unique($targets)), 0, max(1, $maxReports));

        $done = [];
        foreach ($targets as $d) {
            $byAsin = $this->amazonSessionsWithRetry($d);
            if ($byAsin === null) {
                continue;
            }
            $sum = (int) array_sum($byAsin);
            if ($sum <= 0) {
                Log::info("Amazon sessions for {$d} not available yet (".count($byAsin).' ASINs, 0 sessions)');
                continue;
            }
            $this->store('amazon', $d, $sum, 'sp_api_settled');
            $done[$d] = $sum;
        }

        return $done;
    }

    /**
     * Re-fetch the given settled Pacific days from SP-API and overwrite channel_yesterday_views,
     * then rebuild the Amazon Y Views / Y CVR history for those days. Used once to replace the
     * doubled values saved before amazonSessionsByAsin() asked for a single date.
     *
     * @param  list<string>  $dates  Y-m-d
     * @param  bool  $write  false = fetch and report only, nothing is saved
     * @param  null|callable(string, ?int, ?int): void  $progress  (date, stored views, fetched views)
     * @return array<string, int> date => fetched sessions
     */
    public function refetchAmazonSettled(array $dates, bool $write = true, ?callable $progress = null): array
    {
        $stored = [];
        if ($dates !== []) {
            $stored = $this->storedAmazonViews(min($dates));
        }

        $done = [];
        foreach ($dates as $d) {
            $byAsin = $this->amazonSessionsWithRetry($d);
            $sum = $byAsin === null ? 0 : (int) array_sum($byAsin);
            if ($progress) {
                $progress($d, $stored[$d] ?? null, $byAsin === null ? null : $sum);
            }
            if ($byAsin === null || $sum <= 0) {
                continue;
            }
            if ($write) {
                $this->store('amazon', $d, $sum, 'sp_api_settled');
            }
            $done[$d] = $sum;
        }

        if ($write && $done !== []) {
            $this->rebuildAmazonYHistory(array_keys($done));
        }

        return $done;
    }

    /**
     * @return array<string, int> Pacific date => stored Amazon views (> 0 only)
     */
    private function storedAmazonViews(string $since): array
    {
        if (! Schema::hasTable('channel_yesterday_views')) {
            return [];
        }
        $out = [];
        foreach (ChannelYesterdayView::query()->where('channel', 'amazon')->whereDate('snapshot_date', '>=', $since)->get(['snapshot_date', 'views']) as $row) {
            $d = $row->snapshot_date instanceof \DateTimeInterface ? $row->snapshot_date->format('Y-m-d') : (string) $row->snapshot_date;
            $out[$d] = (int) $row->views;
        }

        return $out;
    }

    private function amazonSessionsWithRetry(string $date, int $attempts = 3): ?array
    {
        for ($try = 1; $try <= $attempts; $try++) {
            try {
                return $this->amazonSessionsByAsin($date);
            } catch (\Throwable $e) {
                Log::warning("Amazon sessions {$date} attempt {$try}/{$attempts} failed: ".$e->getMessage());
                if ($try === $attempts || ! str_contains($e->getMessage(), 'QuotaExceeded')) {
                    return null;
                }
                sleep(65);
            }
        }

        return null;
    }

    /**
     * Re-save Y Orders / Y Views / Y CVR history for the days whose Amazon views just landed,
     * and drop Amazon Y Views / Y CVR points that were never backed by a real daily value
     * (they were copies of the rolling sessions_l1 column or 0).
     *
     * @param  list<string>  $settledDates
     */
    private function rebuildAmazonYHistory(array $settledDates): void
    {
        $dates = $settledDates;
        try {
            $dates = array_merge($dates, \App\Support\Marketplace\AmmColumnHistory::purgeUnbackedAmazonYViews());
            // 0-view points (no data pulled) and Temu / Temu 2 / Walmart points no dated source backs.
            $dates = array_merge($dates, \App\Support\Marketplace\AmmColumnHistory::purgeUnbackedYViews());
            // Doba has no views source at all: it must not keep invented history points.
            // (Reverb is excluded: it saves its real daily page-view points below.)
            $dates = array_merge($dates, \App\Support\Marketplace\AmmColumnHistory::purgeChannelYViews('doba'));
        } catch (\Throwable $e) {
            Log::warning('Amazon Y views history purge failed: '.$e->getMessage());
        }

        // Reverb: save yesterday's daily-average point (from the saved daily L30 snapshot).
        $dates[] = Carbon::yesterday(self::TZ)->toDateString();

        foreach (array_values(array_unique($dates)) as $d) {
            try {
                \App\Support\Marketplace\AmmColumnHistory::backfillYesterday(1, Carbon::parse($d, self::TZ));
            } catch (\Throwable $e) {
                Log::warning("Amazon Y views history rebuild failed for {$d}: ".$e->getMessage());
            }
        }
    }

    public function shopifyViewsPublic(string $date): ?int
    {
        return $this->shopifyViews($date);
    }

    /**
     * @return array<string, int>|null path => sessions
     */
    public function shopifyViewsByPath(string $since, string $until): ?array
    {
        $storeUrl = config('services.shopify.store_url');
        $accessToken = config('services.shopify.access_token');
        $apiVersion = config('services.shopify.api_version', '2025-01');
        if (empty($storeUrl) || empty($accessToken)) {
            return null;
        }

        $query = "FROM sessions SHOW sessions"
            ." WHERE landing_page_type = 'Product'"
            ." SINCE {$since} UNTIL {$until}"
            .' GROUP BY landing_page_path'
            .' ORDER BY sessions DESC'
            .' LIMIT 5000';

        $response = Http::withHeaders([
            'X-Shopify-Access-Token' => $accessToken,
            'Content-Type' => 'application/json',
        ])->timeout(120)->post(
            "https://{$storeUrl}/admin/api/{$apiVersion}/graphql.json",
            [
                'query' => 'query($q: String!) { shopifyqlQuery(query: $q) { tableData { rows } parseErrors } }',
                'variables' => ['q' => $query],
            ]
        );

        if (! $response->successful()) {
            throw new \RuntimeException('ShopifyQL HTTP '.$response->status());
        }

        $payload = $response->json();
        $parseErrors = $payload['data']['shopifyqlQuery']['parseErrors'] ?? [];
        if (! empty($parseErrors)) {
            throw new \RuntimeException('ShopifyQL parse errors: '.implode('; ', (array) $parseErrors));
        }

        $byPath = [];
        foreach (($payload['data']['shopifyqlQuery']['tableData']['rows'] ?? []) as $row) {
            $path = $this->normalizeShopifyPath((string) ($row['landing_page_path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $byPath[$path] = ($byPath[$path] ?? 0) + (int) ($row['sessions'] ?? 0);
        }

        return $byPath;
    }

    /**
     * @return array<string, int>|null ASIN => sessions
     */
    public function amazonSessionsByAsin(string $date): ?array
    {
        $accessToken = $this->amazonAccessToken();
        $marketplaceId = config('services.amazon_sp.marketplace_id');
        if (! $accessToken || empty($marketplaceId)) {
            return null;
        }

        // The Sales & Traffic report works in whole dates and truncates the timestamps. A Pacific day
        // converted to UTC (07:00Z → 06:59:59Z next day) therefore spanned TWO dates and returned the sum
        // of both, so every stored 1-day value was about double. Ask for exactly one date instead.
        $ymd = Carbon::parse($date, self::TZ)->toDateString();
        $start = $ymd.'T00:00:00Z';
        $end = $ymd.'T23:59:59Z';

        $create = Http::withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->timeout(60)->post('https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports', [
            'reportType' => 'GET_SALES_AND_TRAFFIC_REPORT',
            'marketplaceIds' => [$marketplaceId],
            'dataStartTime' => $start,
            'dataEndTime' => $end,
            'reportOptions' => ['asinGranularity' => 'CHILD'],
        ]);

        $reportId = $create['reportId'] ?? null;
        if (! $reportId) {
            throw new \RuntimeException('Amazon L1 report create failed: '.$create->body());
        }

        $status = null;
        for ($i = 0; $i < 40; $i++) {
            sleep(15);
            $status = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
            ])->timeout(30)->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports/{$reportId}");
            $processing = $status['processingStatus'] ?? 'UNKNOWN';
            if ($processing === 'DONE') {
                break;
            }
            if (in_array($processing, ['CANCELLED', 'FATAL'], true)) {
                throw new \RuntimeException("Amazon L1 report {$processing}");
            }
        }
        if (($status['processingStatus'] ?? '') !== 'DONE') {
            throw new \RuntimeException('Amazon L1 report timed out');
        }

        // Guard against the two-date regression: Amazon echoes the range it actually used.
        $echoStart = substr((string) ($status['dataStartTime'] ?? ''), 0, 10);
        $echoEnd = substr((string) ($status['dataEndTime'] ?? ''), 0, 10);
        if ($echoStart !== '' && $echoEnd !== '' && ($echoStart !== $ymd || $echoEnd !== $ymd)) {
            Log::warning("Amazon L1 report for {$ymd} covered {$echoStart}..{$echoEnd}; expected a single date");
        }

        $documentId = $status['reportDocumentId'] ?? null;
        if (! $documentId) {
            throw new \RuntimeException('Amazon L1 report missing document');
        }

        $doc = Http::withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->timeout(30)->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/documents/{$documentId}");
        $url = $doc['url'] ?? null;
        if (! $url) {
            throw new \RuntimeException('Amazon L1 report missing download URL');
        }

        $rows = $this->downloadGzRows($url);
        if ($rows === [] || empty($rows[0])) {
            return [];
        }

        $decoded = json_decode($rows[0], true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Amazon L1 report JSON decode failed');
        }

        $byAsin = [];
        foreach (($decoded['salesAndTrafficByAsin'] ?? []) as $asinRow) {
            $asin = (string) ($asinRow['childAsin'] ?? '');
            if ($asin === '') {
                continue;
            }
            $byAsin[$asin] = (int) ($asinRow['trafficByAsin']['sessions'] ?? 0);
        }

        return $byAsin;
    }

    private function normalizeShopifyPath(string $urlOrPath): string
    {
        $raw = trim($urlOrPath);
        if ($raw === '') {
            return '';
        }
        $path = parse_url($raw, PHP_URL_PATH);
        if ($path === null || $path === false || $path === '') {
            $path = str_starts_with($raw, '/') ? $raw : '/'.$raw;
        }
        $path = strtolower(rtrim((string) $path, '/'));
        if (preg_match('#(/products/[^/]+)#', $path, $m)) {
            return $m[1];
        }

        return '';
    }

    public function store(string $channel, string $date, int $views, string $source): void
    {
        if (! Schema::hasTable('channel_yesterday_views')) {
            return;
        }

        ChannelYesterdayView::updateOrCreate(
            ['channel' => $this->key($channel), 'snapshot_date' => $date],
            ['views' => max(0, $views), 'source' => $source]
        );
    }

    private function shopifyViews(string $date): ?int
    {
        $storeUrl = config('services.shopify.store_url');
        $accessToken = config('services.shopify.access_token');
        $apiVersion = config('services.shopify.api_version', '2025-01');
        if (empty($storeUrl) || empty($accessToken)) {
            return null;
        }

        $query = "FROM sessions SHOW sessions"
            ." WHERE landing_page_type = 'Product'"
            ." SINCE {$date} UNTIL {$date}"
            .' GROUP BY landing_page_path'
            .' ORDER BY sessions DESC'
            .' LIMIT 5000';

        $response = Http::withHeaders([
            'X-Shopify-Access-Token' => $accessToken,
            'Content-Type' => 'application/json',
        ])->timeout(120)->post(
            "https://{$storeUrl}/admin/api/{$apiVersion}/graphql.json",
            [
                'query' => 'query($q: String!) { shopifyqlQuery(query: $q) { tableData { rows } parseErrors } }',
                'variables' => ['q' => $query],
            ]
        );

        if (! $response->successful()) {
            throw new \RuntimeException('ShopifyQL HTTP '.$response->status());
        }

        $payload = $response->json();
        $parseErrors = $payload['data']['shopifyqlQuery']['parseErrors'] ?? [];
        if (! empty($parseErrors)) {
            throw new \RuntimeException('ShopifyQL parse errors: '.implode('; ', (array) $parseErrors));
        }
        if (! empty($payload['errors'])) {
            $msgs = array_map(fn ($e) => $e['message'] ?? json_encode($e), $payload['errors']);
            throw new \RuntimeException('ShopifyQL errors: '.implode('; ', $msgs));
        }

        $sum = 0;
        foreach (($payload['data']['shopifyqlQuery']['tableData']['rows'] ?? []) as $row) {
            $sum += (int) ($row['sessions'] ?? 0);
        }

        return $sum;
    }

    private function ebayViews(string $table, string $date): ?int
    {
        if (! Schema::hasTable($table)) {
            return null;
        }

        $prev = Carbon::parse($date, self::TZ)->subDay()->toDateString();
        $rows = DB::table($table)
            ->whereIn('record_date', [$prev, $date])
            ->get(['sku', 'record_date', 'daily_data']);

        $bySku = [];
        foreach ($rows as $row) {
            $sku = strtoupper(trim((string) $row->sku));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $day = Carbon::parse($row->record_date)->toDateString();
            $bySku[$sku][$day] = $this->extractViews($row->daily_data ?? null);
        }

        $sum = 0;
        foreach ($bySku as $days) {
            if (! isset($days[$date], $days[$prev])) {
                continue;
            }
            $sum += MarketplaceViewWindowStore::viewDelta((int) $days[$date], (int) $days[$prev]);
        }

        return $sum;
    }

    private function amazonViews(string $date): ?int
    {
        $byAsin = $this->amazonSessionsByAsin($date);

        return $byAsin === null ? null : array_sum($byAsin);
    }

    private function amazonAccessToken(): ?string
    {
        $res = Http::asForm()->timeout(30)->post('https://api.amazon.com/auth/o2/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => config('services.amazon_sp.refresh_token'),
            'client_id' => config('services.amazon_sp.client_id'),
            'client_secret' => config('services.amazon_sp.client_secret'),
        ]);

        return $res['access_token'] ?? null;
    }

    /**
     * @return list<string>
     */
    private function downloadGzRows(string $url): array
    {
        $response = Http::timeout(120)->get($url);
        if (! $response->ok()) {
            throw new \RuntimeException('Amazon L1 document download failed');
        }

        $gzPath = storage_path('app/temp_yviews_'.uniqid().'.gz');
        $extractedPath = storage_path('app/extracted_yviews_'.uniqid().'.txt');
        file_put_contents($gzPath, $response->body());

        $gz = gzopen($gzPath, 'rb');
        $out = fopen($extractedPath, 'wb');
        if ($gz && $out) {
            while (! gzeof($gz)) {
                fwrite($out, gzread($gz, 4096));
            }
        }
        if ($out) {
            fclose($out);
        }
        if ($gz) {
            gzclose($gz);
        }

        $content = is_file($extractedPath) ? (string) file_get_contents($extractedPath) : '';
        @unlink($gzPath);
        @unlink($extractedPath);

        return $content === '' ? [] : explode("\n", trim($content));
    }

    private function extractViews(mixed $dailyData): int
    {
        if ($dailyData === null || $dailyData === '') {
            return 0;
        }
        $decoded = is_string($dailyData)
            ? (json_decode($dailyData, true) ?: [])
            : (is_array($dailyData) ? $dailyData : []);

        return (int) ($decoded['views'] ?? 0);
    }

    private function key(string $name): string
    {
        $k = preg_replace('/[^a-z0-9]/', '', strtolower($name));

        return match ($k) {
            'ebaytwo', 'ebay2' => 'ebay2',
            'ebaythree', 'ebay3' => 'ebay3',
            'shopifyb2c', 'shopify' => 'shopify',
            'temutwo', 'temu2' => 'temu2',
            'temuthree', 'temu3' => 'temu3',
            default => $k,
        };
    }
}
