<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\FacebookAllAdsSheet;
use App\Models\FacebookB2bB2cOption;
use App\Models\ShopifyMetaCampaign;
use App\Support\GoogleYoutubeCampaignSales;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShopifyAdsMasterController extends Controller
{
    /**
     * Per-request memoization for the Meta sheet aggregations. Computed once by
     * {@see loadFacebookContext()} on the first {@see metaChannelMetrics()} call
     * and reused so adding 8 typed sub-row variants does not multiply DB I/O.
     *
     * @var array{
     *     baseCids: array<string,bool>,
     *     nameToCid: array<string,string>,
     *     chMap: array<string,string>,
     *     adTypeMap: array<string,string>,
     *     spendByCid: array<string, array{spend: float, clicks: float}>,
     *     salesByCid: array<string, array{sold: float, sales: float}>
     * }|null
     */
    private ?array $cachedFbContext = null;

    /**
     * Channel-name delimiter used to mark "sub-row" channels (e.g.
     * "Facebook · G Video"). Detected by both {@see history()} and the
     * frontend so sub-rows don't double-count rolled-up totals.
     */
    public const SUBROW_SEPARATOR = ' · ';

    /**
     * Timezone the history snapshots are stamped in. Pacific
     * (America/Los_Angeles) auto-switches between PST and PDT, so "today"
     * always means the current Pacific business day — matching the other
     * Pacific-based sales windows across the app.
     */
    public const SNAPSHOT_TIMEZONE = 'America/Los_Angeles';

    /**
     * Facebook (CH=FB) spend for Active campaigns only — matches the default
     * Status=active filter on /facebook-ads (Spend badge).
     * Used by /all-marketplace-master FB Marketplace Ads% / Spend / N PFT / N ROI
     * and /facebook-ads TCOS.
     *
     * @return array{spend: float, clicks: float, sold: float, sales: float, active: int}
     */
    public function getFacebookChannelSpend(): array
    {
        try {
            $row = $this->metaChannelMetrics('Facebook', 'FB', null, false, true);
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::getFacebookChannelSpend failed: ' . $e->getMessage());
            $row = [];
        }

        return [
            'spend'  => round((float) ($row['spend'] ?? 0), 2),
            'clicks' => (float) ($row['clicks'] ?? 0),
            'sold'   => (float) ($row['sold'] ?? 0),
            'sales'  => (float) ($row['sales'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
        ];
    }

    /**
     * Rolled-up Spend + TCOS for the parent channels the /shopify-ads-master
     * SPEND / TCOS badges sum (Google Shopping, Google SERP, Youtube ads,
     * TikTok Video Ads, Facebook, Instagram — sub-rows excluded so Facebook · G Video etc. don't
     * double count). Used by the Shopify row on /all-marketplace-master so its
     * Spend and Ads%/TACOS match those badges.
     *
     * Side-effect-free (no snapshot writes) — safe to call multiple times.
     *
     * @return array{
     *     total_spend: float,
     *     net_sales: float,
     *     tcos_pct: float,
     *     breakdown: array<string, float>
     * }
     */
    public function getRolledUpSpend(): array
    {
        // Same set updateBadges() in the blade sums: every non-sub-row from
        // channelTableRows(). The "Facebook" row there is ALL Meta campaigns
        // (FB + Instagram + anything else on the sheet) and the Instagram row is a
        // reference-only sub-row that the badges skip. Summing FB-only + Instagram
        // here previously made the Shopify row's Spend / Ads% on
        // /all-marketplace-master drift from this page's SPEND / TCOS badges.
        // loadFacebookContext() gracefully returns no-op rows when Meta data is
        // absent, so this works even without an active Meta sheet.
        try {
            $rows = $this->googleMetricRows();
            foreach ($this->tiktokRows() as $tt) {
                $rows[] = $tt;
            }
            foreach ($this->tiktok2Rows() as $tt2) {
                $rows[] = $tt2;
            }
            foreach (array_merge($this->pinterestRows(), $this->chatgptRows(), $this->tiktok1WebsiteRows()) as $social) {
                $rows[] = $social;
            }
            $rows[] = $this->metaAllChannelsMetrics('Facebook');
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::getRolledUpSpend rows failed: ' . $e->getMessage());
            $rows = [];
        }

        $totalSpend = 0.0;
        $totalClicks = 0.0;
        $totalSold = 0.0;
        $totalAdSales = 0.0;
        $totalActive = 0;
        $breakdown  = [];
        foreach ($rows as $r) {
            // metricRow() keys the channel name as 'channel' — not 'label'.
            $label = (string) ($r['channel'] ?? 'unknown');
            $spend = (float)  ($r['spend']   ?? 0);
            $totalSpend += $spend;
            $totalClicks += (float) ($r['clicks'] ?? 0);
            $totalSold += (float) ($r['sold'] ?? 0);
            $totalAdSales += (float) ($r['sales'] ?? 0);
            $totalActive += (int) ($r['active'] ?? 0);
            $breakdown[$label] = round($spend, 2);
        }

        $netSales = 0.0;
        try {
            $netSales = $this->shopifyNetSales();
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::getRolledUpSpend netSales failed: ' . $e->getMessage());
        }

        $tcos = $netSales > 0
            ? round(($totalSpend / $netSales) * 100, 2)
            : ($totalSpend > 0 ? 100.0 : 0.0);

        // Same formulas as updateBadges() in the blade.
        $cvr  = $totalClicks > 0 ? ($totalSold / $totalClicks) * 100 : 0.0;
        $acos = $totalAdSales > 0
            ? ($totalSpend / $totalAdSales) * 100
            : ($totalSpend > 0 ? 100.0 : 0.0);

        return [
            'total_spend' => round($totalSpend, 2),
            'net_sales'   => round($netSales, 2),
            'tcos_pct'    => $tcos,
            'clicks'      => (int) round($totalClicks),
            'sold'        => (int) round($totalSold),
            'ad_sales'    => round($totalAdSales, 2),
            'active'      => $totalActive,
            'cvr_pct'     => round($cvr, 2),
            'acos_pct'    => round($acos, 2),
            'breakdown'   => $breakdown,
        ];
    }

    /**
     * One California day of the same spend {@see getRolledUpSpend()} sums for L30: Google Shopping +
     * Google SERP + Youtube ads (every campaign, any status) + Meta (Facebook + Instagram campaigns).
     * Used for Y / T Ads% on /all-marketplace-master so they sit on the same basis as the L30 Ads%
     * (Y Ads% = this ÷ Y Sales, exactly like Amazon's one-day report spend vs its L30 Ads%).
     * Side-effect free.
     *
     * @return array{spend: float, google: float, meta: float, measured: bool}
     */
    public function dailyRolledUpSpend(string $date): array
    {
        $google = 0.0;
        $googleSeen = false;
        try {
            if (Schema::hasTable('google_ads_campaigns')) {
                foreach (['shopping', 'serp', 'youtube'] as $scope) {
                    foreach ($this->googleScopeDaily($scope, $date, $date) as $day) {
                        $google += (float) ($day['spend'] ?? 0);
                        $googleSeen = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::dailyRolledUpSpend google failed: ' . $e->getMessage());
        }

        $meta = 0.0;
        try {
            if (Schema::hasTable('meta_insights_daily') && Schema::hasTable('meta_campaigns')) {
                $chMap = $this->facebookChMap();
                $rows = DB::table('meta_insights_daily as mid')
                    ->join('meta_campaigns as mc', function ($join) {
                        $join->on('mc.id', '=', 'mid.entity_id')
                            ->where('mid.entity_type', 'campaign');
                    })
                    ->whereDate('mid.date_start', $date)
                    ->where('mid.breakdown_hash', md5(json_encode([])))
                    ->groupBy('mc.meta_id')
                    ->selectRaw('mc.meta_id as meta_id')
                    ->selectRaw('SUM(mid.spend) as spend')
                    ->get();
                foreach ($rows as $r) {
                    $code = $chMap[(string) $r->meta_id] ?? null;
                    if ($code === 'FB' || $code === 'Insta') {
                        $meta += (float) $r->spend;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::dailyRolledUpSpend meta failed: ' . $e->getMessage());
        }

        return [
            'spend'    => round($google + $meta, 2),
            'google'   => round($google, 2),
            'meta'     => round($meta, 2),
            // Google imports a full day at a time; no row for the day = not pulled yet.
            'measured' => $googleSeen,
        ];
    }

    /**
     * Google + Meta spend for the last $days days, over the same campaigns as {@see getRolledUpSpend()}
     * (unlike dailyRolledUpSpend(), Meta includes campaigns with no FB / Insta tag). The other
     * L30 sources there (TikTok, Pinterest, ChatGPT) have no daily figures. Null when stale.
     */
    public function recentRolledUpSpend(int $days = 7): ?float
    {
        $yesterday = Carbon::yesterday('America/Los_Angeles')->toDateString();
        $latest = DB::table('google_ads_campaigns')->whereDate('date', '<=', $yesterday)->max('date');
        if (! $latest || Carbon::parse($latest)->lt(Carbon::parse($yesterday)->subDays(3))) {
            return null;
        }

        $spend = 0.0;
        for ($i = 0; $i < $days; $i++) {
            $spend += $this->dailyRolledUpSpend(Carbon::parse($latest)->subDays($i)->toDateString())['google'];
        }

        $batches = $this->facebookLatestBatchPerType();
        if (isset($batches['campaign'])) {
            [$baseCids] = $this->facebookBuildBaseCids($batches['campaign']);
            $cids = array_values(array_filter(
                array_map('strval', array_keys($baseCids)),
                fn ($c) => preg_match('/^\d{6,}$/', $c) === 1
            ));
            $meta = app(\App\Http\Controllers\FacebookAllAdsSheetController::class)->liveMetaCampaignStats($cids, $days);
            if ($meta === null) {
                return null;
            }
            foreach ($meta as $cid => $stats) {
                if (isset($baseCids[(string) $cid])) {
                    $spend += round((float) $stats['spend']);
                }
            }
        }

        return round($spend, 2);
    }

    /**
     * Rolled-up parent channels for Advertisement Master (sub-rows excluded so
     * Facebook · G Video etc. do not double-count the Shopify parent total).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdvertisementMasterChannelRows(): array
    {
        $sep = self::SUBROW_SEPARATOR;
        $parentMetrics = ['spend' => 0.0, 'clicks' => 0, 'sold' => 0, 'sales' => 0.0, 'active' => 0];
        $children = [];

        $flatChildSources = [
            ['Google Shopping', 'shopify_google_shopping', $this->googleShoppingMetrics()],
            ['Google SERP', 'shopify_google_serp', $this->googleSerpMetrics()],
            ['Youtube ads', 'shopify_youtube_ads', $this->googleYoutubeAdsMetrics()],
        ];
        if ($this->showsTiktok()) {
            $flatChildSources[] = ['TikTok Video Ads', 'shopify_tiktok_video_ads', $this->tiktokVideoAdsMetrics()];
        }

        foreach ($flatChildSources as [$label, $source, $row]) {
            $parentMetrics['spend'] += (float) ($row['spend'] ?? 0);
            $parentMetrics['clicks'] += (int) ($row['clicks'] ?? 0);
            $parentMetrics['sold'] += (int) ($row['sold'] ?? 0);
            $parentMetrics['sales'] += (float) ($row['sales'] ?? 0);
            $parentMetrics['active'] += (int) ($row['active'] ?? 0);

            $children[] = self::advertisementMasterMetricRow(
                'Shopify'.$sep.$label,
                $source,
                (object) $row,
                true
            );
        }

        // Facebook row = all Meta campaigns (FB + Instagram) to match the sheet;
        // the Instagram row below is shown for reference only and is not added
        // to the parent again.
        $facebookMetrics = $this->metaAllChannelsMetrics('Facebook');
        $parentMetrics['spend'] += (float) ($facebookMetrics['spend'] ?? 0);
        $parentMetrics['clicks'] += (int) ($facebookMetrics['clicks'] ?? 0);
        $parentMetrics['sold'] += (int) ($facebookMetrics['sold'] ?? 0);
        $parentMetrics['sales'] += (float) ($facebookMetrics['sales'] ?? 0);
        $parentMetrics['active'] += (int) ($facebookMetrics['active'] ?? 0);

        $facebookRow = self::advertisementMasterMetricRow(
            'Shopify'.$sep.'Facebook',
            'shopify_facebook',
            (object) $facebookMetrics,
            true
        );

        $facebookChildren = [];
        foreach ($this->metaAdTypeLenses('shopify_facebook') as [$suffix, $source, $adTypes]) {
            $subMetrics = $this->metaChannelMetrics('Facebook'.$sep.$suffix, 'FB', $adTypes, true);
            $child = self::advertisementMasterMetricRow(
                'Shopify'.$sep.'Facebook'.$sep.$suffix,
                $source,
                (object) $subMetrics,
                true
            );
            $href = $this->metaAdTypePageUrl($adTypes[0] ?? '');
            if ($href !== null) {
                $child['href'] = $href;
            }
            $facebookChildren[] = $child;
        }
        foreach ($this->facebookB2bAdvertisementChildren('Facebook', 'FB') as $child) {
            $facebookChildren[] = $child;
        }
        $facebookRow['_children'] = $facebookChildren;
        $children[] = $facebookRow;

        $instagramMetrics = $this->metaChannelMetrics('Instagram', 'Insta');

        $instagramRow = self::advertisementMasterMetricRow(
            'Shopify'.$sep.'Instagram',
            'shopify_instagram',
            (object) $instagramMetrics,
            true
        );

        $instagramChildren = [];
        foreach ($this->metaAdTypeLenses('shopify_instagram', false) as [$suffix, $source, $adTypes]) {
            $subMetrics = $this->metaChannelMetrics('Instagram'.$sep.$suffix, 'Insta', $adTypes, true);
            $instagramChildren[] = self::advertisementMasterMetricRow(
                'Shopify'.$sep.'Instagram'.$sep.$suffix,
                $source,
                (object) $subMetrics,
                true
            );
        }
        $instagramRow['_children'] = $instagramChildren;
        $children[] = $instagramRow;

        $parent = self::advertisementMasterMetricRow('Shopify', 'shopify', (object) $parentMetrics, false);
        $parent['_children'] = $children;

        return [$parent];
    }

    /**
     * Shopify L30 store net sales — same source as the S Sales badge on
     * /shopify-ads-master.
     */
    public static function advertisementMasterNetSales(): float
    {
        try {
            return round((new self())->shopifyNetSales(), 2);
        } catch (\Throwable $e) {
            \Log::warning('Advertisement Master Shopify net sales lookup failed: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Hook for {@see ShopifyAdsMasterDuplicateController}: which Google
     * channels (Google Shopping, Google SERP, Youtube ads) this page shows.
     *
     * @return array<int, string>
     */
    protected function googleChannels(): array
    {
        return self::GOOGLE_CHANNELS;
    }

    private function showsGoogle(string $channel): bool
    {
        return in_array($channel, $this->googleChannels(), true);
    }

    /** Blade view rendered by index(). Overridden by the duplicate page. */
    protected function viewName(): string
    {
        return 'market-places.shopify_ads_master';
    }

    /** @var array<int, string> */
    private const GOOGLE_CHANNELS = ['Google Shopping', 'Google SERP', 'Youtube ads'];

    public function index(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');
        $latestCampaign = ShopifyMetaCampaign::latest('updated_at')->first();

        return view($this->viewName(), [
            'mode' => $mode,
            'demo' => $demo,
            'latestUpdatedAt' => $latestCampaign?->updated_at
                ? $latestCampaign->updated_at->format('d F, Y h:i A')
                : null,
        ]);
    }

    /**
     * Shopify B2C row from /all-marketplace-master (same saved table the page
     * reads, so Today / L30 / Projected agree) plus its yesterday metrics.
     * Feeds the Today / Yesterday / L30 / Projected panels on this page.
     */
    public function channelSummary()
    {
        $isShopify = static function ($name): bool {
            $k = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $name));

            return $k === 'shopifyb2c' || $k === 'shopify';
        };

        $row = null;
        try {
            $resp = app(\App\Http\Controllers\Channels\ChannelMasterController::class)
                ->getViewChannelDataFast(new Request(['size' => 10000, 'page' => 1]));
            $payload = method_exists($resp, 'getData') ? $resp->getData(true) : [];
            foreach (($payload['data'] ?? []) as $r) {
                if ($isShopify($r['Channel '] ?? ($r['Channel'] ?? ''))) {
                    $row = $r;
                    break;
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::channelSummary row failed: ' . $e->getMessage());
        }

        $yesterday = null;
        try {
            $built = app(\App\Services\Support\YesterdayMarketplaceMetricsService::class)->build();
            foreach (($built['rows'] ?? []) as $r) {
                if ($isShopify($r['channel'] ?? '')) {
                    $yesterday = $r;
                    break;
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster::channelSummary yesterday failed: ' . $e->getMessage());
        }

        if ($this->googleChannels() !== self::GOOGLE_CHANNELS) {
            [$row, $yesterday] = $this->withoutGoogleAdSpend($row, $yesterday);
        }

        return response()->json([
            'status' => 200,
            'row' => $row,
            'yesterday' => $yesterday,
        ]);
    }

    /**
     * The Shopify B2C row on /all-marketplace-master carries Google ad spend
     * (and yesterday's spend is Google only). Redo every ad-dependent field
     * from the rollup without Google so the panels carry no Google data.
     *
     * @param  array<string, mixed>|null  $row
     * @param  array<string, mixed>|null  $yesterday
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function withoutGoogleAdSpend(?array $row, ?array $yesterday): array
    {
        $toFloat = static fn ($v): float => (float) preg_replace('/[^0-9.-]/', '', (string) $v);

        $adsPct = 0.0;
        if ($row !== null) {
            try {
                $rollup = $this->getRolledUpSpend();
                $spend = (float) ($rollup['total_spend'] ?? 0);
                $adsPct = (float) ($rollup['tcos_pct'] ?? 0);

                $l30Sales = $toFloat($row['L30 Sales'] ?? 0);
                $pft = $toFloat($row['Total PFT'] ?? 0);
                $cogs = $toFloat($row['cogs'] ?? 0);
                $gpft = $l30Sales > 0 ? ($pft / $l30Sales) * 100 : 0.0;

                $row['Total Ad Spend'] = round($spend, 2);
                $row['Ads%'] = round($adsPct, 1).'%';
                $row['TACOS %'] = round($adsPct, 1).'%';
                $row['N PFT'] = round($gpft - $adsPct, 1).'%';
                $row['N ROI'] = $cogs > 0 ? round((($pft - $spend) / $cogs) * 100, 1) : 0.0;

                $row['clicks'] = $row['Clicks'] = (int) ($rollup['clicks'] ?? 0);
                $row['ad_sold'] = $row['Ad Sold'] = (int) ($rollup['sold'] ?? 0);
                $row['Ad Sales'] = (float) ($rollup['ad_sales'] ?? 0);
                $row['Ads CVR'] = (float) ($rollup['cvr_pct'] ?? 0);
                $row['ACOS'] = (float) ($rollup['acos_pct'] ?? 0);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster duplicate summary rollup failed: ' . $e->getMessage());
            }

            // Yesterday's ad spend on this row is Google's. Replace it with
            // the non-Google Ads% above applied to yesterday's sales, so the
            // Ads%, Nprft% and NROI in the panel all agree.
            $yDaySales = $toFloat($row['Y Day Sales'] ?? 0);
            $yAdSpend = round($yDaySales * $adsPct / 100, 2);
            $row['Y Ad Spend'] = $yAdSpend;
            $row['Y Spend'] = $yAdSpend;
            $row['Y Ads Measured'] = false;
        }

        if ($yesterday !== null) {
            $yesterday['ad_spend'] = 0.0;
            $yesterday['ads_pct'] = 0.0;
            $yesterday['attributed_ad_sales'] = 0.0;
            $yesterday['acos'] = null;
            $yesterday['npft'] = $yesterday['gpft'] ?? $yesterday['npft'] ?? null;
            $yesterday['nroi'] = $yesterday['groi'] ?? $yesterday['nroi'] ?? null;
        }

        return [$row, $yesterday];
    }

    public function data()
    {
        // Google Shopping ↔ Google SERP partition the same `google_ads_campaigns` rows by
        // campaign-name word boundary on " SEARCH" (matches the /google/shopping/google-shopping
        // and /google/shopping/google-serp pages). Listing both as channels is symmetric to what
        // those pages show, with no double-counting between them.
        //
        // Facebook + Instagram are expandable parent rows (Tabulator data tree, same
        // UX as /advertisement-master). Instagram keeps the four video/carousel
        // types. Facebook also lists every other sheet type (Music Store, Music
        // School, and types saved later). Children keep `is_sub_row=true` so the
        // rolled-up badges and history endpoint skip them — they're slices of the
        // parent, not new channels.
        $rows = $this->channelTableRows();

        $netSales = $this->shopifyNetSales();

        // TCOS = channel Spend / S Sales (store net sales), as a %. Applied
        // recursively so nested children get it too.
        $this->applyTcosToRows($rows, $netSales);

        // Trend dots match the chart's last real move. Google, Facebook, and
        // Instagram charts end on the completed California day, so those
        // cells use that day. Other channels use yesterday. Read before
        // today's snapshot write. ACOS / TCOS invert in the view.
        try {
            // Single source of truth: the dots are the direction of the chart's
            // last two points (same series the trend modal draws).
            $payload = $this->buildHistoryPayload(self::TREND_WINDOW_DAYS, $rows);
            $this->attachTrendsFromSeries($rows, $payload['channels']);
        } catch (\Throwable $e) {
            \Log::warning('Shopify Ads Master trend-from-series failed: ' . $e->getMessage());
            $completed = $this->completedCaliforniaChartEnd()->toDateString();
            $beforeCompleted = Carbon::parse($completed, self::SNAPSHOT_TIMEZONE)->subDay()->toDateString();
            $yesterday = Carbon::now(self::SNAPSHOT_TIMEZONE)->subDay()->toDateString();
            $beforeYesterday = Carbon::parse($yesterday, self::SNAPSHOT_TIMEZONE)->subDay()->toDateString();
            $this->attachTrends(
                $rows,
                $this->snapshotByChannelOn($completed),
                $this->snapshotByChannelOn($beforeCompleted),
                $this->snapshotByChannelOn($yesterday),
                $this->snapshotByChannelOn($beforeYesterday)
            );
        }

        // Persist today's snapshot so the badge trend chart has history. The
        // snapshot table is flat (one row per channel), so flatten the tree
        // first. Never let a snapshot write break the data feed.
        try {
            $this->snapshotChannels($this->flattenRows($rows), $netSales);
        } catch (\Throwable $e) {
            \Log::warning('Shopify Ads Master snapshot failed: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 200,
            'message' => 'Shopify Ads Master data fetched successfully',
            'data' => $rows,
            // Net Sales (gross − discounts) for the last 30 days from the
            // /shopify page, surfaced as the "S Sales" badge.
            'shopify_net_sales' => $netSales,
        ]);
    }

    /**
     * Apply TCOS (Spend / S Sales) to every row and, recursively, to any
     * nested `_children` so parent and child rows both carry the figure.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function applyTcosToRows(array &$rows, float $netSales): void
    {
        foreach ($rows as &$row) {
            $spend = (float) ($row['spend'] ?? 0);
            $row['tcos'] = $netSales > 0
                ? round(($spend / $netSales) * 100, 0)
                : ($spend > 0 ? 100 : 0);

            if (! empty($row['_children']) && is_array($row['_children'])) {
                $this->applyTcosToRows($row['_children'], $netSales);
            }
        }
        unset($row);
    }

    /**
     * Flatten a nested `_children` tree into a single list (parents first,
     * then their children) so snapshotting can persist one row per channel.
     * The `_children` key is stripped from each emitted row.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function flattenRows(array $rows): array
    {
        $flat = [];
        foreach ($rows as $row) {
            $children = $row['_children'] ?? [];
            unset($row['_children']);
            $flat[] = $row;
            if (! empty($children) && is_array($children)) {
                $flat = array_merge($flat, $this->flattenRows($children));
            }
        }

        return $flat;
    }

    /**
     * Snapshot stored for one California day, per channel.
     *
     * @return array<string, array{spend: float, clicks: float, sold: float, sales: float, active: float}>
     */
    private function snapshotByChannelOn(string $date): array
    {
        $rows = DB::table('shopify_ads_master_metric_snapshots')
            ->whereDate('snapshot_date', $date)
            ->get(['channel', 'spend', 'clicks', 'sold', 'sales', 'active']);

        $map = [];
        foreach ($rows as $r) {
            $map[(string) $r->channel] = [
                'spend'  => (float) $r->spend,
                'clicks' => (float) $r->clicks,
                'sold'   => (float) $r->sold,
                'sales'  => (float) $r->sales,
                'active' => (float) ($r->active ?? 0),
            ];
        }

        return $map;
    }

    /**
     * Tag every row (and nested child) with a `trend` map — one direction per
     * metric ('up' | 'down' | 'flat') comparing the current value to the
     * previous Pacific-day snapshot for that channel. Channels with no prior
     * snapshot get a flat (gray) dot so the cell is not blank.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<string, float>>  $endByChannel
     * @param  array<string, array<string, float>>  $priorByChannel
     * @param  array<string, array<string, float>>  $yesterdayByChannel
     * @param  array<string, array<string, float>>  $beforeYesterdayByChannel
     */
    private function attachTrends(array &$rows, array $endByChannel, array $priorByChannel, array $yesterdayByChannel, array $beforeYesterdayByChannel): void
    {
        foreach ($rows as &$row) {
            $channel = (string) ($row['channel'] ?? '');
            $completedChart = $this->chartUsesCompletedDay($channel);
            $row['trend'] = $this->computeTrend(
                $row,
                $completedChart ? ($endByChannel[$channel] ?? null) : ($yesterdayByChannel[$channel] ?? null),
                $completedChart ? ($priorByChannel[$channel] ?? null) : ($beforeYesterdayByChannel[$channel] ?? null)
            );

            if (! empty($row['_children']) && is_array($row['_children'])) {
                $this->attachTrends($row['_children'], $endByChannel, $priorByChannel, $yesterdayByChannel, $beforeYesterdayByChannel);
            }
        }
        unset($row);
    }

    /**
     * Direction of each displayed metric vs the previous day. CVR / ACOS are
     * re-derived from the previous day's raw measures exactly like the current
     * row so the comparison is apples-to-apples. The colour meaning (which way
     * is "good") is applied on the frontend, where ACOS / TCOS are inverted.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, float>|null  $end    last completed California day
     * @param  array<string, float>|null  $prior  the day before that
     * @return array<string, string>
     */
    private function computeTrend(array $row, ?array $end, ?array $prior): array
    {
        if ($end === null && $prior === null) {
            return [
                'spend' => 'flat',
                'clicks' => 'flat',
                'sold' => 'flat',
                'sales' => 'flat',
                'active' => 'flat',
                'cvr' => 'flat',
                'acos' => 'flat',
            ];
        }

        $dir = static function (float $cur, float $was, int $precision = 0): string {
            // Real values, not display-rounded ones: a sub-unit change is
            // still a change, so the dot must not fall back to grey.
            if (abs($cur - $was) < 1e-9) {
                return 'flat';
            }

            return $cur > $was ? 'up' : 'down';
        };

        $metric = function (string $key, int $precision = 0) use ($row, $end, $prior, $dir): string {
            $cur = (float) ($row[$key] ?? 0);
            $endVal = $end !== null ? (float) ($end[$key] ?? 0) : null;
            $priorVal = $prior !== null ? (float) ($prior[$key] ?? 0) : null;

            // Same number as the chart's last day: use that day's dot color.
            if ($endVal !== null && $priorVal !== null && round($cur, $precision) === round($endVal, $precision)) {
                return $dir($endVal, $priorVal, $precision);
            }
            if ($endVal !== null) {
                return $dir($cur, $endVal, $precision);
            }
            if ($priorVal !== null) {
                return $dir($cur, $priorVal, $precision);
            }

            return 'flat';
        };

        $endClicks = $end === null ? 0.0 : (float) ($end['clicks'] ?? 0);
        $endSold = $end === null ? 0.0 : (float) ($end['sold'] ?? 0);
        $endSpend = $end === null ? 0.0 : (float) ($end['spend'] ?? 0);
        $endSales = $end === null ? 0.0 : (float) ($end['sales'] ?? 0);
        $priorClicks = $prior === null ? 0.0 : (float) ($prior['clicks'] ?? 0);
        $priorSold = $prior === null ? 0.0 : (float) ($prior['sold'] ?? 0);
        $priorSpend = $prior === null ? 0.0 : (float) ($prior['spend'] ?? 0);
        $priorSales = $prior === null ? 0.0 : (float) ($prior['sales'] ?? 0);
        $endCvr = $endClicks > 0 ? ($endSold / $endClicks) * 100 : 0;
        $priorCvr = $priorClicks > 0 ? ($priorSold / $priorClicks) * 100 : 0;
        $endAcos = $endSales > 0 ? ($endSpend / $endSales) * 100 : ($endSpend > 0 ? 100 : 0);
        $priorAcos = $priorSales > 0 ? ($priorSpend / $priorSales) * 100 : ($priorSpend > 0 ? 100 : 0);

        $ratio = function (string $key, float $endRatio, float $priorRatio) use ($row, $end, $prior, $dir): string {
            $cur = (float) ($row[$key] ?? 0);
            if ($end !== null && $prior !== null && round($cur, 1) === round($endRatio, 1)) {
                return $dir($endRatio, $priorRatio, 1);
            }
            if ($end !== null) {
                return $dir($cur, $endRatio, 1);
            }
            if ($prior !== null) {
                return $dir($cur, $priorRatio, 1);
            }

            return 'flat';
        };

        return [
            'spend'  => $metric('spend'),
            'clicks' => $metric('clicks'),
            'sold'   => $metric('sold'),
            'sales'  => $metric('sales'),
            'active' => $metric('active'),
            'cvr'    => $ratio('cvr', $endCvr, $priorCvr),
            'acos'   => $ratio('acos', $endAcos, $priorAcos),
        ];
    }

    /** Days of chart series read to colour the table's trend dots. Same as the chart's default L30 window. */
    private const TREND_WINDOW_DAYS = 30;

    /** Pseudo-channel key used to store the store-level S Sales snapshot. */
    private const SSALES_CHANNEL = '__ssales__';

    /**
     * Marketplace sources/tags excluded from the /shopify Net Sales figure.
     * References ShopifyRawDataController::EXCLUDE_SOURCES so the badge always
     * matches what the /shopify and /all-marketplace-master pages show — adding
     * a new marketplace there will flow here automatically.
     */
    private function shopifyExcludeSources(): array
    {
        return \App\Http\Controllers\ShopifyRawDataController::EXCLUDE_SOURCES;
    }

    /**
     * Total Net Sales (gross − discounts) over the last 30 days (PST),
     * mirroring the /shopify page's Net Sales card: shopify_raw_orders with
     * the marketplace exclusions and the "XYZ" SKU filter applied.
     */
    private ?float $cachedShopifyNetSales = null;

    private function shopifyNetSales(): float
    {
        if ($this->cachedShopifyNetSales !== null) {
            return $this->cachedShopifyNetSales;
        }

        // Primary source = the Shopify B2C row's L30 Sales on the Active Channel page
        // (/all-marketplace-master), so TCOS here and Ads% there use the same sales and
        // always agree.
        try {
            $live = \App\Http\Controllers\Sales\ShopifyB2CSalesController::dailySalesBadgeTotals('l30', false);
            $sales = (float) ($live['l30'] ?? 0);
            if ($sales > 0) {
                return $this->cachedShopifyNetSales = round($sales, 2);
            }
        } catch (\Throwable $e) {
            \Log::warning('Shopify B2C L30 sales lookup failed, falling back to /shopify net sales: ' . $e->getMessage());
        }

        try {
            [$dateFrom, $dateTo] = \App\Http\Controllers\ShopifyRawDataController::shopifyDirectL30Range();

            return $this->cachedShopifyNetSales = app(\App\Http\Controllers\ShopifyRawDataController::class)
                ->sumDirectNetSales($dateFrom, $dateTo);
        } catch (\Throwable $e) {
            \Log::warning('Shopify net sales lookup failed: ' . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Save (upsert) every channel row into the history table for the current
     * Pacific (PDT/PST) business day. One row per (snapshot_date, channel),
     * so repeated page loads within the same Pacific day refresh the day's
     * value rather than piling up duplicates — giving the badge trend chart a
     * clean daily history. The store-level S Sales figure is stored under its
     * own pseudo-channel row.
     *
     * @param  array<int, array<string, mixed>>  $rows  flattened channel rows
     */
    private function snapshotChannels(array $rows, float $netSales = 0.0): void
    {
        $now   = Carbon::now(self::SNAPSHOT_TIMEZONE);
        $today = $now->toDateString();

        foreach ($rows as $row) {
            $channel = (string) ($row['channel'] ?? '');
            if ($channel === '') {
                continue;
            }
            $this->saveSnapshotRow($today, $channel, [
                'spend'  => (float) ($row['spend'] ?? 0),
                'clicks' => (float) ($row['clicks'] ?? 0),
                'sold'   => (float) ($row['sold'] ?? 0),
                'sales'  => (float) ($row['sales'] ?? 0),
                'active' => (int) ($row['active'] ?? 0),
            ], $now);
        }

        // Store-level S Sales kept as its own pseudo-channel row (the
        // net-sales figure lives in the `sales` column). Excluded from the
        // channel totals in history().
        $this->saveSnapshotRow($today, self::SSALES_CHANNEL, ['sales' => $netSales], $now);
    }

    /**
     * Upsert a single history row for (snapshot_date, channel). The original
     * `created_at` is preserved on the first insert; only `updated_at` moves
     * on subsequent saves the same Pacific day.
     *
     * @param  array<string, float>  $measures
     */
    private function saveSnapshotRow(string $date, string $channel, array $measures, Carbon $now): void
    {
        $query = DB::table('shopify_ads_master_metric_snapshots')
            ->where('snapshot_date', $date)
            ->where('channel', $channel);

        if ($query->exists()) {
            (clone $query)->update(array_merge($measures, ['updated_at' => $now]));

            return;
        }

        DB::table('shopify_ads_master_metric_snapshots')->insert(array_merge($measures, [
            'snapshot_date' => $date,
            'channel'       => $channel,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]));
    }

    /**
     * Shopify B2C TAcos / Ads% history: the same TCOS points this dashboard charts
     * (rolling L30 ad spend ÷ Shopify L30 sales, one point per day).
     *
     * @return list<array{date: string, value: float}>
     */
    public function tcosChartPoints(int $days): array
    {
        $days = max(1, min(365, $days));
        $payload = $this->buildHistoryPayload($days, null, false);
        $points = [];
        foreach ($payload['labels'] as $i => $ymd) {
            $value = $payload['metrics']['tcos'][$i] ?? null;
            if ($value === null) {
                continue;
            }
            $points[] = [
                'date' => Carbon::parse($ymd, self::SNAPSHOT_TIMEZONE)->format('M d'),
                'value' => (float) $value,
            ];
        }

        return $points;
    }

    /**
     * Badge trend history. Returns a per-day time-series for every badge
     * (spend / clicks / sold / sales / cvr / acos), aggregated across all
     * channels, plus the same broken out per channel so the chart can show
     * either the rolled-up total or a single channel.
     *
     *   GET /shopify-ads-master/history?days=32
     */
    public function history(Request $request)
    {
        $days = max(1, min(365, (int) $request->query('days', 32)));
        $payload = $this->buildHistoryPayload($days);

        return response()->json([
            'status'   => 200,
            'days'     => $days,
            'labels'   => array_map(
                fn ($d) => Carbon::parse($d, self::SNAPSHOT_TIMEZONE)->format('M d'),
                $payload['labels']
            ),
            'metrics'  => $payload['metrics'],
            'channels' => $payload['channels'],
        ]);
    }

    /**
     * One builder for the chart series. The trend chart (history()) and the
     * table's trend dots (data()) both read it, so a dot colour is always the
     * same direction the chart's last two points show.
     *
     * @param  array<int, array<string, mixed>>|null  $tableRows  rows data() already built (skips a second read)
     * @return array{labels: array<int, string>, metrics: array<string, array<int, float|null>>, channels: array<string, array<string, array<int, float|null>>>}
     */
    private function buildHistoryPayload(int $days, ?array $tableRows = null, bool $persist = true): array
    {
        $this->ratioOverrides = [];
        // Google, Facebook, and Instagram end on the last completed California
        // day. Other channels still include today, so the loaded range covers both.
        $todayC = Carbon::now(self::SNAPSHOT_TIMEZONE)->startOfDay();
        $googleEndC = $this->completedCaliforniaChartEnd();
        $fromC = $googleEndC->copy()->subDays($days - 1);
        $todayFrom = $todayC->copy()->subDays($days - 1);
        if ($todayFrom->lt($fromC)) {
            $fromC = $todayFrom;
        }
        $endC = $todayC->greaterThan($googleEndC) ? $todayC : $googleEndC;
        $from = $fromC->toDateString();

        $rows = DB::table('shopify_ads_master_metric_snapshots')
            ->where('snapshot_date', '>=', $from)
            ->when(
                $this->googleChannels() !== self::GOOGLE_CHANNELS,
                fn ($q) => $q->whereNotIn('channel', array_diff(self::GOOGLE_CHANNELS, $this->googleChannels()))
            )
            ->orderBy('snapshot_date')
            ->get(['snapshot_date', 'channel', 'spend', 'clicks', 'sold', 'sales', 'active']);

        // Group the raw measures by date (totals) and by date+channel.
        // The store-level S Sales pseudo-channel is kept aside so it never
        // inflates the channel totals.
        $byDate     = [];   // date => [spend, clicks, sold, sales]
        $byChannel  = [];   // channel => date => [...]
        $ssalesByDate = []; // date => net sales
        $savedKeys  = [];   // channel|date already stored — do not overwrite
        foreach ($rows as $r) {
            // DATE columns can come back as Y-m-d or Y-m-d H:i:s. Keep the
            // calendar day only so a snapshot is not dropped as "no data".
            $d  = substr((string) $r->snapshot_date, 0, 10);
            $ch = (string) $r->channel;
            $savedKeys[$ch.'|'.$d] = true;

            if ($ch === self::SSALES_CHANNEL) {
                $ssalesByDate[$d] = (float) $r->sales;
                continue;
            }

            // Sub-row channels (e.g. "Facebook · G Video") are slices of their
            // parent (Facebook) — keep their own per-channel series so the
            // trend modal can lens to them, but skip from the rolled-up byDate
            // total so the parent isn't double-counted.
            $isSubRow = str_contains($ch, self::SUBROW_SEPARATOR);

            $byChannel[$ch][$d] = [
                'spend'  => (float) $r->spend,
                'clicks' => (float) $r->clicks,
                'sold'   => (float) $r->sold,
                'sales'  => (float) $r->sales,
                'active' => (float) ($r->active ?? 0),
            ];

            if ($isSubRow) {
                continue;
            }

            $byDate[$d] ??= ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0, 'active' => 0.0];
            $byDate[$d]['spend']  += (float) $r->spend;
            $byDate[$d]['clicks'] += (float) $r->clicks;
            $byDate[$d]['sold']   += (float) $r->sold;
            $byDate[$d]['sales']  += (float) $r->sales;
            $byDate[$d]['active'] += (float) ($r->active ?? 0);
        }

        // Continuous calendar window ending today (California). The last point
        // is the same day as the table. Google channel charts drop today later.
        $end = $endC->toDateString();
        $labels = [];
        $cursor = Carbon::parse($from, self::SNAPSHOT_TIMEZONE)->startOfDay();
        $endC = Carbon::parse($end, self::SNAPSHOT_TIMEZONE)->startOfDay();
        while ($cursor->lte($endC)) {
            $labels[] = $cursor->toDateString();
            $cursor->addDay();
        }

        $refreshedSold = [];
        $this->fillHistoryFromSources($labels, $byChannel, $ssalesByDate, $refreshedSold);
        if ($persist) {
            $this->persistCalculatedHistory($byChannel, $ssalesByDate, $savedKeys, $refreshedSold);
        }
        $byDate = $this->rollupParentChannels($byChannel, $labels);
        $chartChannels = $this->withoutOpenGoogleDays($byChannel);
        if ($tableRows === null) {
            $tableRows = $this->channelTableRows();
            $this->applyTcosToRows($tableRows, $this->shopifyNetSales());
        }
        $this->alignChartsWithCells($chartChannels, $tableRows);

        $metrics = $this->buildMetricSeries($byDate, $labels, $ssalesByDate);
        $metrics['ssales'] = array_map(
            fn ($d) => array_key_exists($d, $ssalesByDate) ? round($ssalesByDate[$d], 2) : null,
            $labels
        );
        $this->alignTotalChartWithBadges($metrics, $labels, $tableRows);
        $channels = $this->buildChannelSeries($chartChannels, $labels, $ssalesByDate);
        $this->alignChannelTcosWithCells($channels, $tableRows);
        $this->alignChannelRatiosWithCells($channels, $tableRows);

        return ['labels' => $labels, 'metrics' => $metrics, 'channels' => $channels];
    }

    /**
     * CVR / ACOS on the chart's last point are the cell's own numbers. Some
     * cells (Facebook, Google Shopping) take CVR / ACOS from a narrower set of
     * campaigns than the raw measures carry, so re-deriving them would differ.
     *
     * @param  array<string, array<string, array<int, float|null>>>  $channels
     * @param  array<int, array<string, mixed>>  $tableRows
     */
    private function alignChannelRatiosWithCells(array &$channels, array $tableRows): void
    {
        foreach ($this->flattenRows($tableRows) as $row) {
            $channel = (string) ($row['channel'] ?? '');
            if ($channel === '') {
                continue;
            }
            foreach (['cvr' => 1, 'acos' => 0] as $metric => $precision) {
                if (! isset($channels[$channel][$metric])) {
                    continue;
                }
                $series = $channels[$channel][$metric];
                for ($i = count($series) - 1; $i >= 0; $i--) {
                    if ($series[$i] === null) {
                        continue;
                    }
                    // Channels with per-day ratio overrides keep one decimal on ACOS
                    // so the last point matches the earlier ones (65.7, not 66).
                    $digits = ($metric === 'acos' && isset($this->ratioOverrides[$channel])) ? 1 : $precision;
                    $channels[$channel][$metric][$i] = round((float) ($row[$metric] ?? 0), $digits);
                    break;
                }
            }
        }
    }

    /**
     * Per-channel CVR / ACOS for days whose cell definition differs from the
     * plain sold÷clicks / spend÷sales of the stored measures (channel => day
     * => [cvr, acos]). Rebuilt on every history build, never stored.
     *
     * @var array<string, array<string, array{cvr: float, acos: float}>>
     */
    private array $ratioOverrides = [];

    /**
     * Table trend dots read from the chart series, so a dot is always the
     * direction of the chart's last two points. No stored-day lookup, so a day
     * nobody opened the page on can no longer turn a dot grey.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<string, array<int, float|null>>>  $channelSeries
     */
    private function attachTrendsFromSeries(array &$rows, array $channelSeries): void
    {
        foreach ($rows as &$row) {
            $channel = (string) ($row['channel'] ?? '');
            $trend = [];
            foreach (['spend' => 0, 'clicks' => 0, 'sold' => 0, 'sales' => 0, 'active' => 0, 'cvr' => 1, 'acos' => 1] as $metric => $precision) {
                $trend[$metric] = $this->seriesDirection($channelSeries[$channel][$metric] ?? [], $precision);
            }
            $row['trend'] = $trend;

            if (! empty($row['_children']) && is_array($row['_children'])) {
                $this->attachTrendsFromSeries($row['_children'], $channelSeries);
            }
        }
        unset($row);
    }

    /**
     * Direction of the last point vs the previous recorded point, using the
     * real stored values (the chart's dot uses the same rule). $precision is
     * kept for call-site compatibility only.
     *
     * @param  array<int, float|int|null>  $series
     */
    private function seriesDirection(array $series, int $precision): string
    {
        $last = null;
        $prev = null;
        for ($i = count($series) - 1; $i >= 0; $i--) {
            if ($series[$i] === null) {
                continue;
            }
            if ($last === null) {
                $last = (float) $series[$i];
            } else {
                $prev = (float) $series[$i];
                break;
            }
        }
        if ($last === null || $prev === null) {
            return 'flat';
        }
        // Compare the stored series values as-is (already rounded when the
        // series was built). Re-rounding to whole units here hid real changes
        // such as $2,271.40 -> $2,271.33 and left the dot grey even though the
        // chart's delta label showed the move.
        if (abs($last - $prev) < 1e-9) {
            // Data is present for both days and genuinely unchanged -> 'same'
            // (yellow dot). Zero on both days is just "no activity" -> 'flat' (grey).
            return abs($last) < 1e-9 ? 'flat' : 'same';
        }

        return $last > $prev ? 'up' : 'down';
    }

    /**
     * Fill calendar days that /shopify-ads-master itself never snapshotted.
     *
     * Google Ads and Shopify orders are stored per day, so each missing day
     * is the same L30 window the badges use (that day and the 29 before it).
     * Meta and TikTok campaign snapshots are already that L30 total for the
     * day they were saved, so a missing day uses that day's snapshot sum.
     *
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, float>  $ssalesByDate
     * @param  array<string, bool>  $refreshedSold  channel|date whose sold/sales came from the source
     */
    private function fillHistoryFromSources(array $labels, array &$byChannel, array &$ssalesByDate, array &$refreshedSold): void
    {
        if ($labels === []) {
            return;
        }

        if ($this->googleChannels() !== []) {
            try {
                $this->fillGoogleHistory($labels, $byChannel, $refreshedSold);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster history Google backfill failed: ' . $e->getMessage());
            }
        }

        try {
            $this->fillMetaHistory($labels, $byChannel, $refreshedSold);
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster history Meta backfill failed: ' . $e->getMessage());
        }

        if ($this->showsTiktok()) {
            try {
                $this->fillTiktokHistory($labels, $byChannel, $refreshedSold);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster history TikTok backfill failed: ' . $e->getMessage());
            }
        }

        try {
            $this->fillShopifySalesHistory($labels, $ssalesByDate);
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster history Shopify sales backfill failed: ' . $e->getMessage());
        }
    }

    /**
     * Store source-calculated days that this page never snapshotted.
     * Existing rows are left alone. The chart then reads this table.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, float>  $ssalesByDate
     * @param  array<string, bool>  $savedKeys  channel|date
     * @param  array<string, bool>  $refreshedSold  channel|date
     */
    private function persistCalculatedHistory(array $byChannel, array $ssalesByDate, array $savedKeys, array $refreshedSold = []): void
    {
        $now = Carbon::now(self::SNAPSHOT_TIMEZONE)->toDateTimeString();
        $rows = [];

        foreach ($byChannel as $channel => $perDay) {
            foreach ($perDay as $date => $m) {
                if (isset($savedKeys[$channel.'|'.$date])) {
                    continue;
                }
                $rows[] = [
                    'snapshot_date' => $date,
                    'channel'       => $channel,
                    'spend'         => round((float) ($m['spend'] ?? 0), 2),
                    'clicks'        => round((float) ($m['clicks'] ?? 0), 2),
                    'sold'          => round((float) ($m['sold'] ?? 0), 2),
                    'sales'         => round((float) ($m['sales'] ?? 0), 2),
                    'active'        => (int) round((float) ($m['active'] ?? 0)),
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }
        }

        foreach ($ssalesByDate as $date => $sales) {
            if (isset($savedKeys[self::SSALES_CHANNEL.'|'.$date])) {
                continue;
            }
            $rows[] = [
                'snapshot_date' => $date,
                'channel'       => self::SSALES_CHANNEL,
                'spend'         => 0,
                'clicks'        => 0,
                'sold'          => 0,
                'sales'         => round((float) $sales, 2),
                'active'        => 0,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            try {
                DB::table('shopify_ads_master_metric_snapshots')->insertOrIgnore($chunk);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster history persist failed: ' . $e->getMessage());
            }
        }

        // Page-open rows keep spend and clicks. Sold and ads sales are
        // rewritten from the source window so a later GA4 sync, or YouTube's
        // actual-else-conversions rule, is what the chart stores.
        foreach ($refreshedSold as $key => $_) {
            [$channel, $date] = explode('|', (string) $key, 2);
            $m = $byChannel[$channel][$date] ?? null;
            if ($m === null) {
                continue;
            }
            try {
                DB::table('shopify_ads_master_metric_snapshots')
                    ->where('snapshot_date', $date)
                    ->where('channel', $channel)
                    ->update([
                        'spend'      => round((float) ($m['spend'] ?? 0), 2),
                        'clicks'     => round((float) ($m['clicks'] ?? 0), 2),
                        'sold'       => round((float) ($m['sold'] ?? 0), 2),
                        'sales'      => round((float) ($m['sales'] ?? 0), 2),
                        'active'     => (int) round((float) ($m['active'] ?? 0)),
                        'updated_at' => $now,
                    ]);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster history sold refresh failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Parent-channel totals for the rolled-up chart. Sub-rows stay out so
     * Facebook · G Video is not added on top of Facebook.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @return array<string, array<string, float>>
     */
    private function rollupParentChannels(array $byChannel, array $labels = []): array
    {
        $byDate = [];
        foreach ($byChannel as $channel => $perDay) {
            // Instagram is a reference row already inside the Facebook (all
            // Meta) row, flagged is_sub_row in the table, so it is not added.
            if (str_contains((string) $channel, self::SUBROW_SEPARATOR) || $channel === 'Instagram') {
                continue;
            }
            // Hidden TikTok rows can still sit in old snapshots. The live Ads%
            // total skips them, so the chart total has to skip them too.
            if (! $this->showsTiktok() && in_array($channel, ['TikTok Video Ads', 'TikTok'], true)) {
                continue;
            }
            if (! $this->showsTiktok2() && $channel === 'TikTok 2 Video Ads') {
                continue;
            }
            // A day inside a channel's recorded range with no row of its own
            // (nobody opened the page, no source data) holds the last known
            // value, so the rolled-up total does not dip by that channel's share.
            if ($labels !== [] && $perDay !== []) {
                $known = array_keys($perDay);
                $first = min($known);
                $last = max($known);
                $held = null;
                foreach ($labels as $day) {
                    if ($day < $first || $day > $last) {
                        continue;
                    }
                    if (isset($perDay[$day])) {
                        $held = $perDay[$day];
                    } elseif ($held !== null) {
                        $perDay[$day] = $held;
                    }
                }
            }
            foreach ($perDay as $date => $m) {
                $byDate[$date] ??= ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0, 'active' => 0.0];
                $byDate[$date]['spend']  += (float) ($m['spend'] ?? 0);
                $byDate[$date]['clicks'] += (float) ($m['clicks'] ?? 0);
                $byDate[$date]['sold']   += (float) ($m['sold'] ?? 0);
                $byDate[$date]['sales']  += (float) ($m['sales'] ?? 0);
                $byDate[$date]['active'] += (float) ($m['active'] ?? 0);
            }
        }

        return $byDate;
    }

    /**
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array{spend: float, clicks: float, sold: float, sales: float, active?: float}  $measures
     */
    private function putHistoryDay(array &$byChannel, string $channel, string $date, array $measures): void
    {
        if (isset($byChannel[$channel][$date])) {
            return;
        }

        $byChannel[$channel][$date] = [
            'spend'  => round((float) ($measures['spend'] ?? 0), 2),
            'clicks' => (float) ($measures['clicks'] ?? 0),
            'sold'   => (float) ($measures['sold'] ?? 0),
            'sales'  => round((float) ($measures['sales'] ?? 0), 2),
            'active' => (float) ($measures['active'] ?? 0),
        ];
    }

    /**
     * Replace a day this page already snapshotted with the source measures.
     * Returns true when the day already existed.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array{spend?: float, clicks?: float, sold?: float, sales?: float}  $measures
     * @param  array<string, bool>  $refreshedSold
     */
    private function refreshSoldSales(array &$byChannel, string $channel, string $date, array $measures, array &$refreshedSold, bool $syncSpend = false): bool
    {
        if (! isset($byChannel[$channel][$date])) {
            return false;
        }

        $sold = round((float) ($measures['sold'] ?? 0), 2);
        $sales = round((float) ($measures['sales'] ?? 0), 2);
        $spend = round((float) ($measures['spend'] ?? $byChannel[$channel][$date]['spend'] ?? 0), 2);
        $clicks = round((float) ($measures['clicks'] ?? $byChannel[$channel][$date]['clicks'] ?? 0), 2);
        $currentSold = round((float) ($byChannel[$channel][$date]['sold'] ?? 0), 2);
        $currentSales = round((float) ($byChannel[$channel][$date]['sales'] ?? 0), 2);
        $currentSpend = round((float) ($byChannel[$channel][$date]['spend'] ?? 0), 2);
        $currentClicks = round((float) ($byChannel[$channel][$date]['clicks'] ?? 0), 2);
        $syncActive = $syncSpend && array_key_exists('active', $measures);
        $active = (float) ($measures['active'] ?? 0);
        $currentActive = (float) ($byChannel[$channel][$date]['active'] ?? 0);
        $spendSame = ! $syncSpend || (abs($currentSpend - $spend) < 0.005 && abs($currentClicks - $clicks) < 0.005);
        $activeSame = ! $syncActive || abs($currentActive - $active) < 0.5;
        if (abs($currentSold - $sold) < 0.005 && abs($currentSales - $sales) < 0.005 && $spendSame && $activeSame) {
            return true;
        }

        $byChannel[$channel][$date]['sold'] = $sold;
        $byChannel[$channel][$date]['sales'] = $sales;
        if ($syncSpend) {
            $byChannel[$channel][$date]['spend'] = $spend;
            $byChannel[$channel][$date]['clicks'] = $clicks;
        }
        if ($syncActive) {
            $byChannel[$channel][$date]['active'] = $active;
        }
        $refreshedSold[$channel.'|'.$date] = true;

        return true;
    }

    /**
     * Google, Facebook, and Instagram charts stop on the last completed
     * California day, the same end date as the Google Shopping page.
     */
    private function chartUsesCompletedDay(string $channel): bool
    {
        if (in_array($channel, ['Google Shopping', 'Google SERP', 'Youtube ads', 'Facebook', 'Instagram'], true)) {
            return true;
        }

        return str_starts_with($channel, 'Facebook'.self::SUBROW_SEPARATOR)
            || str_starts_with($channel, 'Instagram'.self::SUBROW_SEPARATOR);
    }

    /**
     * Same channel rows the table cells show.
     *
     * @return array<int, array<string, mixed>>
     */
    private function channelTableRows(): array
    {
        $sep = self::SUBROW_SEPARATOR;

        $facebook = $this->metaAllChannelsMetrics('Facebook');
        $facebook['_children'] = [];
        foreach ($this->metaAdTypeLenses('shopify_facebook') as [$suffix, , $adTypes]) {
            $facebook['_children'][] = $this->metaChannelMetrics('Facebook'.$sep.$suffix, 'FB', $adTypes, true);
        }
        foreach ($this->facebookB2bOptionNames() as $tag) {
            $facebook['_children'][] = $this->metaChannelMetrics('Facebook'.$sep.$tag, 'FB', null, true, false, $tag);
        }

        // Reference row: already included in the Facebook (all Meta) row above,
        // so it is flagged as a sub-row and skipped when totals are summed.
        $instagram = $this->metaChannelMetrics('Instagram', 'Insta', null, true);
        $instagram['_children'] = [];
        foreach ($this->metaAdTypeLenses('shopify_instagram', false) as [$suffix, , $adTypes]) {
            $instagram['_children'][] = $this->metaChannelMetrics('Instagram'.$sep.$suffix, 'Insta', $adTypes, true);
        }

        return array_merge($this->googleMetricRows(), $this->tiktokRows(), $this->tiktok2Rows(), $this->pinterestRows(), $this->chatgptRows(), $this->tiktok1WebsiteRows(), [
            $facebook,
            $instagram,
        ]);
    }

    /**
     * Each chart's last point is the number in that row's cell. Google
     * Shopping ads sales is the cell value, not an older saved day.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<int, array<string, mixed>>  $tableRows
     */
    private function alignChartsWithCells(array &$byChannel, array $tableRows): void
    {
        $completed = $this->completedCaliforniaChartEnd()->toDateString();
        $today = Carbon::now(self::SNAPSHOT_TIMEZONE)->toDateString();
        foreach ($this->flattenRows($tableRows) as $row) {
            $channel = (string) ($row['channel'] ?? '');
            if ($channel === '') {
                continue;
            }
            $day = $this->chartUsesCompletedDay($channel) ? $completed : $today;
            $byChannel[$channel][$day] = $this->chartMeasuresFromRow($row);
        }
    }

    /**
     * TCOS on the chart uses that day's store sales. The cell uses the
     * current Shopify net sales, so the last point is set to the cell.
     *
     * @param  array<string, array<string, array<int, float|null>>>  $channels
     * @param  array<int, array<string, mixed>>  $tableRows
     */
    private function alignChannelTcosWithCells(array &$channels, array $tableRows): void
    {
        foreach ($this->flattenRows($tableRows) as $row) {
            $channel = (string) ($row['channel'] ?? '');
            if ($channel === '' || ! isset($channels[$channel]['tcos'])) {
                continue;
            }
            $series = $channels[$channel]['tcos'];
            for ($i = count($series) - 1; $i >= 0; $i--) {
                if ($series[$i] === null) {
                    continue;
                }
                $channels[$channel]['tcos'][$i] = round((float) ($row['tcos'] ?? 0), 2);
                break;
            }
        }
    }

    /**
     * The rolled-up chart's last point matches the page badges, which are
     * the sum of the parent cells.
     *
     * @param  array<string, array<int, float|null>>  $metrics
     * @param  array<int, string>  $labels
     * @param  array<int, array<string, mixed>>  $tableRows
     */
    private function alignTotalChartWithBadges(array &$metrics, array $labels, array $tableRows): void
    {
        if ($labels === []) {
            return;
        }
        $last = count($labels) - 1;
        $spend = $clicks = $sold = $sales = $active = 0.0;
        foreach ($tableRows as $row) {
            if (! empty($row['is_sub_row'])) {
                continue;
            }
            $spend += (float) ($row['spend'] ?? 0);
            $clicks += (float) ($row['clicks'] ?? 0);
            $sold += (float) ($row['sold'] ?? 0);
            $sales += (float) ($row['sales'] ?? 0);
            $active += (float) ($row['active'] ?? 0);
        }
        $net = $this->shopifyNetSales();
        $metrics['spend'][$last] = round($spend, 2);
        $metrics['clicks'][$last] = (int) round($clicks);
        $metrics['sold'][$last] = (int) round($sold);
        $metrics['sales'][$last] = round($sales, 2);
        $metrics['active'][$last] = (int) round($active);
        $metrics['cvr'][$last] = $clicks > 0 ? round(($sold / $clicks) * 100, 1) : 0;
        $metrics['acos'][$last] = $sales > 0
            ? (int) round(($spend / $sales) * 100)
            : ($spend > 0 ? 100 : 0);
        $metrics['tcos'][$last] = $net > 0
            ? round(($spend / $net) * 100, 2)
            : ($spend > 0 ? 100 : 0);
        $metrics['ssales'][$last] = round($net, 2);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{spend: float, clicks: float, sold: float, sales: float, active: float}
     */
    private function chartMeasuresFromRow(array $row): array
    {
        return [
            'spend'  => (float) ($row['spend'] ?? 0),
            'clicks' => (float) ($row['clicks'] ?? 0),
            'sold'   => (float) ($row['sold'] ?? 0),
            'sales'  => (float) ($row['sales'] ?? 0),
            'active' => (float) ($row['active'] ?? 0),
        ];
    }

    /**
     * Drop the unfinished California day from Google, Facebook, and Instagram.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @return array<string, array<string, array<string, float>>>
     */
    private function withoutOpenGoogleDays(array $byChannel): array
    {
        $chartEnd = $this->completedCaliforniaChartEnd()->toDateString();
        foreach (array_keys($byChannel) as $channel) {
            if (! $this->chartUsesCompletedDay((string) $channel)) {
                continue;
            }
            foreach (array_keys($byChannel[$channel]) as $day) {
                if ($day > $chartEnd) {
                    unset($byChannel[$channel][$day]);
                }
            }
        }

        return $byChannel;
    }

    /**
     * Last completed California day, same rule as the Google Shopping chart.
     * Today in America/Los_Angeles is left off because that day is not finished,
     * and the end is never later than the newest google_ads_campaigns date.
     */
    private function completedCaliforniaChartEnd(): Carbon
    {
        $tz = self::SNAPSHOT_TIMEZONE;
        $usYesterday = Carbon::now($tz)->subDay()->startOfDay();

        $maxDateStr = null;
        try {
            // The duplicate page carries no Google data, so Google's newest
            // date must not shorten its charts.
            if ($this->googleChannels() !== [] && Schema::hasTable('google_ads_campaigns')) {
                $maxDateStr = DB::table('google_ads_campaigns')->whereNotNull('date')->max('date');
            }
        } catch (\Throwable) {
            $maxDateStr = null;
        }

        if ($maxDateStr !== null && $maxDateStr !== '') {
            $maxData = Carbon::parse(substr((string) $maxDateStr, 0, 10), $tz)->startOfDay();
            if ($maxData->lt($usYesterday)) {
                return $maxData;
            }
        }

        return $usYesterday;
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, bool>  $refreshedSold
     */
    private function fillGoogleHistory(array $labels, array &$byChannel, array &$refreshedSold): void
    {
        if (! Schema::hasTable('google_ads_campaigns')) {
            return;
        }

        $end = $labels[array_key_last($labels)];
        $start = Carbon::parse($labels[0], self::SNAPSHOT_TIMEZONE)->subDays(29)->toDateString();

        foreach ([
            'Google Shopping' => 'shopping',
            'Google SERP'     => 'serp',
        ] as $channel => $scope) {
            if (! $this->showsGoogle($channel)) {
                continue;
            }
            if ($scope === 'shopping') {
                try {
                    $this->writeL30AllShoppingHistory($labels, $byChannel, $refreshedSold);

                    continue;
                } catch (\Throwable $e) {
                    \Log::warning('ShopifyAdsMaster Google Shopping L30 All history failed, using fallback: ' . $e->getMessage());
                }
            }
            $daily = $this->googleScopeDaily($scope, $start, $end);
            $active = $this->googleActiveByDate($scope, $start, $end);
            $pageSold = $this->googlePageSoldByDate($scope, $labels[0], $end);
            // Sold / sales come from Google (GA4) only, exactly like the
            // /google/shopping/google-shopping page — no Shopify B2C override.
            $tableSold = [];
            // The Google Shopping cell takes CLICKS / CVR / ACOS from the
            // ENABLED campaigns only, so every day of the chart does too.
            $enabledDaily = $scope === 'shopping' ? $this->googleEnabledScopeDaily($scope, $start, $end) : null;
            $this->writeRollingGoogleChannel($byChannel, $labels, $channel, $daily, $active, $pageSold, $tableSold, $refreshedSold, $enabledDaily);
        }

        if ($this->showsGoogle('Youtube ads')) {
            $this->writeRollingYoutubeChannel(
                $byChannel,
                $labels,
                $this->googleYoutubeCampaignDays($start, $end),
                $this->googleActiveByDate('youtube', $start, $end),
                $this->googlePageSoldByDate('youtube', $labels[0], $end),
                $refreshedSold
            );
        }
    }

    /**
     * Sold and ads sales the Google grid chart saved for each day
     * (google_ads_sbgt_snapshots). That is the number on /google/shopping.
     *
     * @return array<string, array{spend: float, clicks: float, sold: float, sales: float}>
     */
    private function googlePageSoldByDate(string $channelKey, string $start, string $end): array
    {
        if (! Schema::hasTable('google_ads_sbgt_snapshots')
            || ! Schema::hasColumn('google_ads_sbgt_snapshots', 'sold_l30')) {
            return [];
        }

        $rows = DB::table('google_ads_sbgt_snapshots')
            ->where('channel', $channelKey)
            ->whereBetween('snapshot_date', [$start, $end])
            ->whereNotNull('sold_l30')
            ->groupBy('snapshot_date')
            ->selectRaw('snapshot_date')
            ->selectRaw('SUM(COALESCE(sold_l30, 0)) as sold')
            ->selectRaw('SUM(COALESCE(sales_l30, 0)) as sales')
            ->selectRaw('SUM(COALESCE(spend_l30, 0)) as spend')
            ->selectRaw('SUM(COALESCE(clicks_l30, 0)) as clicks')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[substr((string) $r->snapshot_date, 0, 10)] = [
                'spend'  => (float) $r->spend,
                'clicks' => (float) $r->clicks,
                'sold'   => (float) $r->sold,
                'sales'  => (float) $r->sales,
            ];
        }

        return $out;
    }

    /**
     * Active Channel Shopify B2C ad sold / ad sales, already calculated into
     * channel_master_daily_data. Used when Google has no campaign row for that day.
     *
     * @return array<string, array{sold: float, sales: float}>
     */
    private function shopifyB2cAdSoldByDate(string $start, string $end): array
    {
        if (! Schema::hasTable('channel_master_daily_data')) {
            return [];
        }

        $rows = DB::table('channel_master_daily_data')
            ->where('channel', 'shopifyb2c')
            ->whereBetween('snapshot_date', [$start, $end])
            ->get(['snapshot_date', 'summary_data']);

        $out = [];
        foreach ($rows as $r) {
            $summary = json_decode((string) $r->summary_data, true);
            if (! is_array($summary) || ! array_key_exists('ad_sold', $summary)) {
                continue;
            }
            $out[substr((string) $r->snapshot_date, 0, 10)] = [
                'sold'  => (float) $summary['ad_sold'],
                'sales' => (float) ($summary['ad_sales'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{spend: float, clicks: float, sold: float, sales: float}>
     */
    private function googleScopeDaily(string $scope, string $start, string $end): array
    {
        $query = DB::table('google_ads_campaigns')
            ->whereNotNull('campaign_id')
            ->whereNotNull('date')
            ->whereBetween('date', [$start, $end]);
        $this->applyGoogleScope($query, $scope);

        $rows = $query
            ->select('date')
            ->selectRaw('SUM(metrics_cost_micros) / 1000000 as spend')
            ->selectRaw('SUM(metrics_clicks) as clicks')
            ->selectRaw('SUM(ga4_actual_sold_units) as sold')
            ->selectRaw('COALESCE(SUM(ga4_actual_revenue), 0) as sales')
            ->groupBy('date')
            ->get();

        $daily = [];
        foreach ($rows as $r) {
            $daily[substr((string) $r->date, 0, 10)] = [
                'spend'  => (float) $r->spend,
                'clicks' => (float) $r->clicks,
                'sold'   => (float) $r->sold,
                'sales'  => (float) $r->sales,
            ];
        }

        return $daily;
    }

    /**
     * Same daily totals as {@see googleScopeDaily()}, limited to the campaigns
     * the cell treats as ENABLED (latest row ENABLED).
     *
     * @return array<string, array{spend: float, clicks: float, sold: float, sales: float}>
     */
    private function googleEnabledScopeDaily(string $scope, string $start, string $end): array
    {
        $ids = $this->googleAdsEnabledCampaignIds($scope, $this->googleShoppingDateBoundaries());
        $daily = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('google_ads_campaigns')
                ->whereIn('campaign_id', $chunk)
                ->whereNotNull('date')
                ->whereBetween('date', [$start, $end])
                ->select('date')
                ->selectRaw('SUM(metrics_cost_micros) / 1000000 as spend')
                ->selectRaw('SUM(metrics_clicks) as clicks')
                ->selectRaw('SUM(ga4_actual_sold_units) as sold')
                ->selectRaw('COALESCE(SUM(ga4_actual_revenue), 0) as sales')
                ->groupBy('date')
                ->get();
            foreach ($rows as $r) {
                $d = substr((string) $r->date, 0, 10);
                $daily[$d] ??= ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0];
                $daily[$d]['spend'] += (float) $r->spend;
                $daily[$d]['clicks'] += (float) $r->clicks;
                $daily[$d]['sold'] += (float) $r->sold;
                $daily[$d]['sales'] += (float) $r->sales;
            }
        }

        return $daily;
    }

    /**
     * Per campaign, per day. YouTube sales are lifted on the L30 campaign
     * total, which a pre-summed daily total cannot do.
     *
     * @return array<string, array{name: string, days: array<string, array{spend: float, clicks: float, sold_actual: float, sold_fallback: float, sales_actual: float, sales_fallback: float}>}>
     */
    private function googleYoutubeCampaignDays(string $start, string $end): array
    {
        $query = DB::table('google_ads_campaigns')
            ->whereNotNull('campaign_id')
            ->whereNotNull('date')
            ->whereBetween('date', [$start, $end]);
        $this->applyGoogleScope($query, 'youtube');

        $rows = $query
            ->select('date', 'campaign_id')
            ->selectRaw('MAX(campaign_name) as campaign_name')
            ->selectRaw('SUM(metrics_cost_micros) / 1000000 as spend')
            ->selectRaw('SUM(metrics_clicks) as clicks')
            ->selectRaw('SUM(ga4_actual_sold_units) as sold_actual')
            ->selectRaw('SUM(ga4_sold_units) as sold_fallback')
            ->selectRaw('SUM(ga4_actual_revenue) as sales_actual')
            ->selectRaw('SUM(ga4_ad_sales) as sales_fallback')
            ->groupBy('date', 'campaign_id')
            ->get();

        $byCampaign = [];
        foreach ($rows as $r) {
            $cid = (string) $r->campaign_id;
            $byCampaign[$cid] ??= ['name' => (string) ($r->campaign_name ?? ''), 'days' => []];
            if ($byCampaign[$cid]['name'] === '' && $r->campaign_name) {
                $byCampaign[$cid]['name'] = (string) $r->campaign_name;
            }
            $byCampaign[$cid]['days'][substr((string) $r->date, 0, 10)] = [
                'spend'          => (float) $r->spend,
                'clicks'         => (float) $r->clicks,
                'sold_actual'    => (float) $r->sold_actual,
                'sold_fallback'  => (float) $r->sold_fallback,
                'sales_actual'   => (float) $r->sales_actual,
                'sales_fallback' => (float) $r->sales_fallback,
            ];
        }

        return $byCampaign;
    }

    /**
     * @return array<string, float> date => enabled campaign count
     */
    private function googleActiveByDate(string $scope, string $start, string $end): array
    {
        $query = DB::table('google_ads_campaigns')
            ->whereNotNull('campaign_id')
            ->whereNotNull('date')
            ->whereBetween('date', [$start, $end])
            ->whereRaw('UPPER(TRIM(COALESCE(campaign_status, ""))) = ?', ['ENABLED']);
        $this->applyGoogleScope($query, $scope);

        $rows = $query
            ->select('date')
            ->selectRaw('COUNT(DISTINCT campaign_id) as active')
            ->groupBy('date')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[substr((string) $r->date, 0, 10)] = (float) $r->active;
        }

        return $out;
    }

    private function applyGoogleScope($query, string $scope): void
    {
        if ($scope === 'shopping') {
            $query->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% SEARCH%'])
                ->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% YT']);
        } elseif ($scope === 'serp') {
            $query->whereRaw('UPPER(campaign_name) LIKE ?', ['% SEARCH%']);
        } elseif ($scope === 'youtube') {
            $query->whereRaw('UPPER(campaign_name) LIKE ?', ['% YT']);
        }
    }

    /**
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<int, string>  $labels
     * @param  array<string, array{spend: float, clicks: float, sold: float, sales: float}>  $daily
     * @param  array<string, float>  $activeByDate
     * @param  array<string, array{spend: float, clicks: float, sold: float, sales: float}>  $pageSold
     * @param  array<string, array{sold: float, sales: float}>  $tableSold
     * @param  array<string, bool>  $refreshedSold
     */
    private function writeRollingGoogleChannel(array &$byChannel, array $labels, string $channel, array $daily, array $activeByDate, array $pageSold, array $tableSold, array &$refreshedSold, ?array $enabledDaily = null): void
    {
        $googleEnd = $this->completedCaliforniaChartEnd()->toDateString();
        foreach ($labels as $day) {
            if ($day > $googleEnd) {
                continue;
            }
            $enabledSum = $enabledDaily !== null ? $this->sumDailyWindow($enabledDaily, $day, 30) : null;
            $sum = $this->sumDailyWindow($daily, $day, 30);
            if (isset($pageSold[$day])) {
                // Same totals the Google Shopping / SERP / YouTube chart saved
                // for this California day (google_ads_sbgt_snapshots).
                $measures = [
                    'spend'  => (float) $pageSold[$day]['spend'],
                    'clicks' => (float) $pageSold[$day]['clicks'],
                    'sold'   => (float) $pageSold[$day]['sold'],
                    'sales'  => (float) $pageSold[$day]['sales'],
                    'active' => $this->activeOnOrBefore($activeByDate, $day),
                ];
            } elseif ($sum !== null) {
                $sum['active'] = $this->activeOnOrBefore($activeByDate, $day);
                $measures = $sum;
            } elseif (isset($tableSold[$day])) {
                $measures = [
                    'spend'  => 0.0,
                    'clicks' => 0.0,
                    'sold'   => (float) $tableSold[$day]['sold'],
                    'sales'  => (float) $tableSold[$day]['sales'],
                    'active' => 0.0,
                ];
            } else {
                continue;
            }
            // Google has no campaign row for this day. Use the sold Active
            // Channel already calculated into channel_master_daily_data.
            if (! isset($daily[$day]) && isset($tableSold[$day])) {
                $measures['sold'] = (float) $tableSold[$day]['sold'];
                $measures['sales'] = (float) $tableSold[$day]['sales'];
            }
            if ($enabledSum !== null) {
                $measures['clicks'] = (float) $enabledSum['clicks'];
                $this->ratioOverrides[$channel][$day] = [
                    'cvr'  => $enabledSum['clicks'] > 0 ? round(($enabledSum['sold'] / $enabledSum['clicks']) * 100, 1) : 0.0,
                    'acos' => $enabledSum['sales'] > 0
                        ? round(($enabledSum['spend'] / $enabledSum['sales']) * 100, 0)
                        : ($enabledSum['spend'] > 0 ? 100.0 : 0.0),
                ];
            }
            if ($this->refreshSoldSales($byChannel, $channel, $day, $measures, $refreshedSold, true)) {
                continue;
            }
            $this->putHistoryDay($byChannel, $channel, $day, $measures);
        }
    }

    /**
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<int, string>  $labels  
     * @param  array<string, array{name: string, days: array<string, array<string, float>>}>  $byCampaign
     * @param  array<string, float>  $activeByDate
     * @param  array<string, array{spend: float, clicks: float, sold: float, sales: float}>  $pageSold
     * @param  array<string, bool>  $refreshedSold 
     */                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 
    private function writeRollingYoutubeChannel(array &$byChannel, array $labels, array $byCampaign, array $activeByDate, array $pageSold, array &$refreshedSold): void
    {
        $channel = 'Youtube ads';
        $googleEnd = $this->completedCaliforniaChartEnd()->toDateString();
        foreach ($labels as $day) {
            if ($day > $googleEnd) {
                continue;
            }
            if (isset($pageSold[$day])) {                   
                $measures = [
                    'spend'  => (float) $pageSold[$day]['spend'],
                    'clicks' => (float) $pageSold[$day]['clicks'],
                    'sold'   => (float) $pageSold[$day]['sold'],
                    'sales'  => (float) $pageSold[$day]['sales'],
                    'active' => $this->activeOnOrBefore($activeByDate, $day),
                ];
                if ($this->refreshSoldSales($byChannel, $channel, $day, $measures, $refreshedSold, true)) {
                    continue;
                }
                $this->putHistoryDay($byChannel, $channel, $day, $measures);
                continue;
            }
            $end = $day;
            $start = Carbon::parse($day, self::SNAPSHOT_TIMEZONE)->subDays(29)->toDateString();
            $spend = 0.0;
            $clicks = 0.0;
            $sold = 0.0;
            $sales = 0.0;
            $saw = false;

            foreach ($byCampaign as $campaign) {
                $sp = $cl = $soldActual = $soldFallback = $salesActual = $salesFallback = 0.0;
                foreach ($campaign['days'] as $date => $m) {
                    if ($date < $start || $date > $end) {
                        continue;
                    }
                    $saw = true;
                    $sp += (float) $m['spend'];
                    $cl += (float) $m['clicks'];
                    $soldActual += (float) $m['sold_actual'];
                    $soldFallback += (float) $m['sold_fallback'];
                    $salesActual += (float) $m['sales_actual'];
                    $salesFallback += (float) $m['sales_fallback'];
                }
                if ($sp == 0.0 && $cl == 0.0 && $soldActual == 0.0 && $soldFallback == 0.0 && $salesActual == 0.0 && $salesFallback == 0.0) {
                    continue;
                }
                $cSold = $soldActual > 0 ? $soldActual : $soldFallback;
                $cSales = $salesActual > 0 ? $salesActual : $salesFallback;
                $spend += $sp;
                $clicks += $cl;
                $sold += $cSold;
                $sales += GoogleYoutubeCampaignSales::lift($cSales, $cSold, $campaign['name']);
            }

            if (! $saw) {
                continue;
            }

            $measures = [
                'spend'  => $spend,
                'clicks' => $clicks,
                'sold'   => $sold,
                'sales'  => $sales,
                'active' => $this->activeOnOrBefore($activeByDate, $day),
            ];
            if ($this->refreshSoldSales($byChannel, $channel, $day, $measures, $refreshedSold, true)) {
                continue;
            }
            $this->putHistoryDay($byChannel, $channel, $day, $measures);
        }
    }

    /**
     * @param  array<string, array{spend: float, clicks: float, sold: float, sales: float}>  $daily
     * @return array{spend: float, clicks: float, sold: float, sales: float}|null
     */
    private function sumDailyWindow(array $daily, string $day, int $window): ?array
    {
        $start = Carbon::parse($day, self::SNAPSHOT_TIMEZONE)->subDays($window - 1)->toDateString();
        $sum = ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0];
        $saw = false;
        $cursor = Carbon::parse($start, self::SNAPSHOT_TIMEZONE);
        $end = Carbon::parse($day, self::SNAPSHOT_TIMEZONE);
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            if (isset($daily[$key])) {
                $saw = true;
                $sum['spend'] += (float) $daily[$key]['spend'];
                $sum['clicks'] += (float) $daily[$key]['clicks'];
                $sum['sold'] += (float) $daily[$key]['sold'];
                $sum['sales'] += (float) $daily[$key]['sales'];
            }
            $cursor->addDay();
        }

        return $saw ? $sum : null;
    }

    /**
     * @param  array<string, float>  $activeByDate
     */
    private function activeOnOrBefore(array $activeByDate, string $day): float
    {
        if (isset($activeByDate[$day])) {
            return (float) $activeByDate[$day];
        }
        $cursor = Carbon::parse($day, self::SNAPSHOT_TIMEZONE)->subDay();
        $floor = Carbon::parse($day, self::SNAPSHOT_TIMEZONE)->subDays(29);
        while ($cursor->gte($floor)) {
            $key = $cursor->toDateString();
            if (isset($activeByDate[$key])) {
                return (float) $activeByDate[$key];
            }
            $cursor->subDay();
        }

        return 0.0;
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, bool>  $refreshedSold
     */
    private function fillMetaHistory(array $labels, array &$byChannel, array &$refreshedSold): void
    {
        if (Schema::hasTable('facebook_campaign_metric_snapshots')) {
            $this->fillMetaFromCampaignSnapshots($labels, $byChannel, $refreshedSold);
        }

        // Days the Facebook sheet was not opened still have a real daily
        // spend/click/purchase row in meta_insights_daily. Roll those into
        // the same L30 total the badges use so the line keeps moving.
        $this->fillMetaFromInsights($labels, $byChannel);
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, bool>  $refreshedSold
     */
    private function fillMetaFromCampaignSnapshots(array $labels, array &$byChannel, array &$refreshedSold): void
    {
        $from = $labels[0];
        $end = $labels[array_key_last($labels)];
        $rows = DB::table('facebook_campaign_metric_snapshots')
            ->whereBetween('snapshot_date', [$from, $end])
            ->get(['campaign_id', 'snapshot_date', 'spend', 'clk', 'sold', 'sales']);

        if ($rows->isEmpty()) {
            return;
        }

        $ctx = $this->loadFacebookContext();
        $chMap = $ctx['chMap'] ?? $this->facebookChMap();
        $baseCids = $ctx['baseCids'] ?? [];
        $adTypeMap = $this->facebookAdTypeMap();
        $subByType = $this->metaSubChannelsByAdType();

        // The cells count a campaign as ACTIVE only when its Meta delivery is
        // "Active", and the Facebook parent cell takes CLICKS from those same
        // campaigns. Campaign snapshots carry no delivery state, so the days
        // are rebuilt with the current Active set. Without this a backfilled
        // day counted every campaign (34 active, 5,000 clicks) next to a
        // page-open day (16 active, 3,000 clicks).
        $activeCids = $ctx['activeCids'] ?? [];

        /** @var array<string, array<string, array{spend: float, clicks: float, sold: float, sales: float, active: float, clicks_active: float}>> $bucket */
        $bucket = [];
        foreach ($rows as $r) {
            $cid = (string) $r->campaign_id;
            $parent = $this->metaHistoryParent($cid, $chMap, $baseCids);
            if ($parent === null) {
                continue;
            }
            $code = $chMap[$cid] ?? null;
            $date = substr((string) $r->snapshot_date, 0, 10);
            $isActive = $activeCids === [] ? true : ! empty($activeCids[$cid]);
            $this->addMetaBucket($bucket, $parent, $date, $r, $isActive);
            if ($code === 'Insta') {
                // The Facebook row is all Meta; Instagram is a reference row inside it.
                $this->addMetaBucket($bucket, 'Facebook', $date, $r, $isActive);
            }

            $adType = mb_strtoupper(trim((string) ($adTypeMap[$cid] ?? '')));
            foreach ($subByType[$adType] ?? [] as $subChannel) {
                if (! str_starts_with($subChannel, $parent . self::SUBROW_SEPARATOR)) {
                    continue;
                }
                $this->addMetaBucket($bucket, $subChannel, $date, $r, $isActive);
            }
        }

        foreach ($bucket as $channel => $perDay) {
            foreach ($labels as $day) {
                if (! isset($perDay[$day])) {
                    continue;
                }
                if ($channel === 'Facebook') {
                    $b = $perDay[$day];
                    $perDay[$day]['clicks'] = $b['clicks_active'];
                    // The cell's CVR / ACOS are Active campaigns only too.
                    $this->ratioOverrides['Facebook'][$day] = [
                        'cvr'  => $b['clicks_active'] > 0 ? round(($b['sold_active'] / $b['clicks_active']) * 100, 1) : 0.0,
                        'acos' => $b['sales_active'] > 0
                            ? round(($b['spend_active'] / $b['sales_active']) * 100, 0)
                            : ($b['spend_active'] > 0 ? 100.0 : 0.0),
                    ];
                }
                // Spend, clicks and active are re-synced from the campaign
                // snapshots so older mixed-definition rows heal themselves.
                if ($this->refreshSoldSales($byChannel, $channel, $day, $perDay[$day], $refreshedSold, true)) {
                    continue;
                }
                $this->putHistoryDay($byChannel, $channel, $day, $perDay[$day]);
            }
        }
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     */
    private function fillMetaFromInsights(array $labels, array &$byChannel): void
    {
        if (! Schema::hasTable('meta_insights_daily') || ! Schema::hasTable('meta_campaigns')) {
            return;
        }

        $end = $labels[array_key_last($labels)];
        $start = Carbon::parse($labels[0], self::SNAPSHOT_TIMEZONE)->subDays(29)->toDateString();

        $rows = DB::table('meta_insights_daily as mid')
            ->join('meta_campaigns as mc', function ($join) {
                $join->on('mc.id', '=', 'mid.entity_id')
                    ->where('mid.entity_type', 'campaign');
            })
            ->whereBetween('mid.date_start', [$start, $end])
            ->where('mid.breakdown_hash', md5(json_encode([])))
            ->groupBy('mid.date_start', 'mc.meta_id')
            ->selectRaw('mid.date_start as d, mc.meta_id as meta_id')
            ->selectRaw('SUM(mid.spend) as spend')
            ->selectRaw('SUM(mid.clicks) as clicks')
            ->selectRaw('SUM(mid.purchases) as sold')
            ->selectRaw('SUM(mid.action_values) as sales')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $ctx = $this->loadFacebookContext();
        $chMap = $ctx['chMap'] ?? $this->facebookChMap();
        $baseCids = $ctx['baseCids'] ?? [];
        $adTypeMap = $this->facebookAdTypeMap();
        $subByType = $this->metaSubChannelsByAdType();
        $activeSet = $ctx['activeCids'] ?? [];
        $facebookClicksActiveOnly = $activeSet === [] ? null : $activeSet;

        /** @var array<string, array<string, array{spend: float, clicks: float, sold: float, sales: float}>> $daily */
        $daily = [];
        foreach ($rows as $r) {
            $cid = (string) $r->meta_id;
            $parent = $this->metaHistoryParent($cid, $chMap, $baseCids);
            if ($parent === null) {
                continue;
            }
            $code = $chMap[$cid] ?? null;
            $date = substr((string) $r->d, 0, 10);
            $this->addInsightDay($daily, $parent, $date, $r, $parent === 'Facebook' ? $facebookClicksActiveOnly : null);
            if ($code === 'Insta') {
                // Facebook row = all Meta, Instagram included.
                $this->addInsightDay($daily, 'Facebook', $date, $r, $facebookClicksActiveOnly);
            }

            $adType = mb_strtoupper(trim((string) ($adTypeMap[$cid] ?? '')));
            foreach ($subByType[$adType] ?? [] as $subChannel) {
                if (! str_starts_with($subChannel, $parent . self::SUBROW_SEPARATOR)) {
                    continue;
                }
                $this->addInsightDay($daily, $subChannel, $date, $r);
            }
        }

        foreach ($daily as $channel => $perDay) {
            // Insights carry no campaign delivery state; hold the last known
            // active count so the ACTIVE line does not fall to 0 on these days.
            $lastActive = 0.0;
            foreach ($labels as $day) {
                if (isset($byChannel[$channel][$day])) {
                    $lastActive = (float) ($byChannel[$channel][$day]['active'] ?? $lastActive);
                    continue;
                }
                $sum = $this->sumDailyWindow($perDay, $day, 30);
                $measures = $sum ?? ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0];
                $measures['active'] = $lastActive;
                $this->putHistoryDay($byChannel, $channel, $day, $measures);
            }
        }
    }

    /**
     * @param  array<string, array<string, array{spend: float, clicks: float, sold: float, sales: float}>>  $daily
     */
    private function addInsightDay(array &$daily, string $channel, string $date, object $row, ?array $activeOnlyClicks = null): void
    {
        $daily[$channel][$date] ??= ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0];
        $daily[$channel][$date]['spend'] += (float) $row->spend;
        // The Facebook cell counts clicks of Active campaigns only.
        if ($activeOnlyClicks === null || ! empty($activeOnlyClicks[(string) $row->meta_id])) {
            $daily[$channel][$date]['clicks'] += (float) $row->clicks;
        }
        $daily[$channel][$date]['sold'] += (float) $row->sold;
        $daily[$channel][$date]['sales'] += (float) $row->sales;
    }

    /**
     * @param  array<string, array<string, array{spend: float, clicks: float, sold: float, sales: float, active: float}>>  $bucket
     */
    private function addMetaBucket(array &$bucket, string $channel, string $date, object $row, bool $isActive = true): void
    {
        $bucket[$channel][$date] ??= [
            'spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0, 'active' => 0.0,
            'clicks_active' => 0.0, 'spend_active' => 0.0, 'sold_active' => 0.0, 'sales_active' => 0.0,
        ];
        $bucket[$channel][$date]['spend'] += (float) $row->spend;
        $bucket[$channel][$date]['clicks'] += (float) $row->clk;
        $bucket[$channel][$date]['sold'] += (float) $row->sold;
        $bucket[$channel][$date]['sales'] += (float) $row->sales;
        if ($isActive) {
            $bucket[$channel][$date]['active'] += 1;
            $bucket[$channel][$date]['clicks_active'] += (float) $row->clk;
            $bucket[$channel][$date]['spend_active'] += (float) $row->spend;
            $bucket[$channel][$date]['sold_active'] += (float) $row->sold;
            $bucket[$channel][$date]['sales_active'] += (float) $row->sales;
        }
    }

    /**
     * Uppercase ad type => channel names such as "Facebook · G Video".
     *
     * @return array<string, list<string>>
     */
    private function metaSubChannelsByAdType(): array
    {
        $out = [];
        foreach (['Facebook' => true, 'Instagram' => false] as $parent => $includeSheetTypes) {
            foreach ($this->metaAdTypeLenses(strtolower($parent), $includeSheetTypes) as [$label, $source, $types]) {
                unset($source);
                foreach ($types as $type) {
                    $key = mb_strtoupper(trim((string) $type));
                    if ($key === '') {
                        continue;
                    }
                    $out[$key][] = $parent . self::SUBROW_SEPARATOR . $label;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, bool>  $refreshedSold
     */
    private function fillTiktokHistory(array $labels, array &$byChannel, array &$refreshedSold): void
    {
        if (! Schema::hasTable('tiktok_campaign_metric_snapshots')) {
            return;
        }

        $channel = 'TikTok Video Ads';
        $rows = DB::table('tiktok_campaign_metric_snapshots')
            ->whereBetween('snapshot_date', [$labels[0], $labels[array_key_last($labels)]])
            ->select('snapshot_date')
            ->selectRaw('SUM(spend) as spend')
            ->selectRaw('SUM(clk) as clicks')
            ->selectRaw('SUM(sold) as sold')
            ->selectRaw('SUM(sales) as sales')
            ->selectRaw('COUNT(DISTINCT campaign_id) as active')
            ->groupBy('snapshot_date')
            ->get();

        foreach ($rows as $r) {
            $day = substr((string) $r->snapshot_date, 0, 10);
            if (! in_array($day, $labels, true)) {
                continue;
            }
            $measures = [
                'spend'  => (float) $r->spend,
                'clicks' => (float) $r->clicks,
                'sold'   => (float) $r->sold,
                'sales'  => (float) $r->sales,
                'active' => (float) $r->active,
            ];
            if ($this->refreshSoldSales($byChannel, $channel, $day, $measures, $refreshedSold)) {
                continue;
            }
            $this->putHistoryDay($byChannel, $channel, $day, $measures);
        }
    }

    /**
     * Store net sales, same exclusions as the Shopify Sales badge, rolled
     * into an L30 total for each chart day.
     *
     * @param  array<int, string>  $labels
     * @param  array<string, float>  $ssalesByDate
     */
    private function fillShopifySalesHistory(array $labels, array &$ssalesByDate): void
    {
        if (! Schema::hasTable('shopify_raw_orders')) {
            return;
        }

        $end = $labels[array_key_last($labels)];
        $start = Carbon::parse($labels[0], self::SNAPSHOT_TIMEZONE)->subDays(29)->toDateString();

        $query = DB::table('shopify_raw_orders')
            ->whereRaw('DATE(order_date) >= ?', [$start])
            ->whereRaw('DATE(order_date) <= ?', [$end]);
        \App\Http\Controllers\ShopifyRawDataController::applyDirectExclusions($query);

        $rows = $query
            ->selectRaw('DATE(order_date) as d')
            ->selectRaw('SUM(net_sales) as sales')
            ->groupBy(DB::raw('DATE(order_date)'))
            ->get();

        $daily = [];
        foreach ($rows as $r) {
            $daily[substr((string) $r->d, 0, 10)] = [
                'spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => (float) $r->sales,
            ];
        }

        if ($daily === []) {
            return;
        }

        foreach ($labels as $day) {
            if (array_key_exists($day, $ssalesByDate)) {
                continue;
            }
            $sum = $this->sumDailyWindow($daily, $day, 30);
            $ssalesByDate[$day] = round((float) ($sum['sales'] ?? 0), 2);
        }
    }

    /**
     * Turn the per-day raw measures into the badge series (with CVR /
     * ACOS derived exactly like the badges / table do). Days with no
     * stored or calculated row stay null.
     *
     * @param  array<string, array<string, float>>  $byDate
     * @param  array<int, string>  $labels
     * @param  array<string, float>  $ssalesByDate  date => store net sales (for TCOS)
     * @return array<string, array<int, float|null>>
     */
    private function buildMetricSeries(array $byDate, array $labels, array $ssalesByDate = []): array
    {
        $series = ['spend' => [], 'clicks' => [], 'sold' => [], 'sales' => [], 'active' => [], 'cvr' => [], 'acos' => [], 'tcos' => []];
        foreach ($labels as $d) {
            if (! isset($byDate[$d])) {
                $series['spend'][]  = null;
                $series['clicks'][] = null;
                $series['sold'][]   = null;
                $series['sales'][]  = null;
                $series['active'][] = null;
                $series['cvr'][]    = null;
                $series['acos'][]   = null;
                $series['tcos'][]   = null;
                continue;
            }

            $m = $byDate[$d];
            $series['spend'][]  = round($m['spend'], 2);
            $series['clicks'][] = (int) round($m['clicks']);
            $series['sold'][]   = (int) round($m['sold']);
            $series['sales'][]  = round($m['sales'], 2);
            $series['active'][] = (int) round($m['active'] ?? 0);
            $series['cvr'][]    = $m['clicks'] > 0 ? round(($m['sold'] / $m['clicks']) * 100, 1) : 0;
            $series['acos'][]   = $m['sales'] > 0
                ? round(($m['spend'] / $m['sales']) * 100, 0)
                : ($m['spend'] > 0 ? 100 : 0);
            // TCOS = Spend / S Sales (store net sales). Keep 2 decimals so a
            // real day-over-day move still colours the chart even when the
            // 1-decimal label looks unchanged (36.89 → 36.70 both show 36.9%).
            $ss = $ssalesByDate[$d] ?? 0;
            $series['tcos'][]   = $ss > 0
                ? round(($m['spend'] / $ss) * 100, 2)
                : ($m['spend'] > 0 ? 100 : 0);
        }
        return $series;
    }

    /**
     * Per-channel badge series, aligned to the same date labels. Missing
     * days stay null; the chart repeats the previous value for those days.
     *
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<int, string>  $labels
     * @param  array<string, float>  $ssalesByDate
     * @return array<string, array<string, array<int, float|null>>>
     */
    private function buildChannelSeries(array $byChannel, array $labels, array $ssalesByDate = []): array
    {
        $out = [];
        foreach ($byChannel as $channel => $perDay) {
            $byDate = [];
            foreach ($labels as $d) {
                if (isset($perDay[$d])) {
                    $byDate[$d] = $perDay[$d];
                }
            }
            $out[$channel] = $this->buildMetricSeries($byDate, $labels, $ssalesByDate);
            foreach ($labels as $i => $d) {
                if (isset($byDate[$d], $this->ratioOverrides[$channel][$d])) {
                    $out[$channel]['cvr'][$i] = $this->ratioOverrides[$channel][$d]['cvr'];
                    $out[$channel]['acos'][$i] = $this->ratioOverrides[$channel][$d]['acos'];
                }
            }
        }
        return $out;
    }

    /**
     * Metric rows of the Google channels this page shows, in table order.
     *
     * @return array<int, array<string, mixed>>
     */
    private function googleMetricRows(): array
    {
        $rows = [];
        if ($this->showsGoogle('Google Shopping')) {
            $rows[] = $this->googleShoppingMetrics();
        }
        if ($this->showsGoogle('Google SERP')) {
            $rows[] = $this->googleSerpMetrics();
        }
        if ($this->showsGoogle('Youtube ads')) {
            $rows[] = $this->googleYoutubeAdsMetrics();
        }

        return $rows;
    }

    private function googleShoppingMetrics(): array
    {
        return $this->googleAdsChannelMetrics('Google Shopping', 'shopping');
    }

    /**
     * Google SERP totals (campaigns whose name contains the word "SEARCH" — same scope as
     * /google/shopping/google-serp). Leading-space matcher avoids false-positives like
     * "RESEARCH". Complementary to {@see googleShoppingMetrics()} so the two channels
     * partition `google_ads_campaigns` rows without overlap.
     */
    private function googleSerpMetrics(): array
    {
        return $this->googleAdsChannelMetrics('Google SERP', 'serp');
    }

    /**
     * YouTube ads totals (campaigns whose name ends with " YT" — same scope as
     * /google/shopping/youtube-ads).
     */
    private function googleYoutubeAdsMetrics(): array
    {
        return $this->googleAdsChannelMetrics('Youtube ads', 'youtube');
    }

    /** The TikTok (Tiktok 1 shop GMV) row is hidden on the Shopify Ads Dashboard; the Social Media Ads Manager copy shows it. */
    protected function showsTiktok(): bool
    {
        return false;
    }

    /** The TikTok 2 (Tiktok 2 shop GMV) row is hidden on every page built on this controller. */
    protected function showsTiktok2(): bool
    {
        return false;
    }

    /** @return array<int, array<string, mixed>> the TikTok row (empty when this page hides it) */
    private function tiktokRows(): array
    {
        return $this->showsTiktok() ? [$this->tiktokVideoAdsMetrics()] : [];
    }

    /**
     * Pinterest row, linked to the /pinterest-ads page. The Pinterest Ads page has no spend / clicks /
     * sales source yet, so every figure reads 0 until Pinterest ad data is connected; fill $row
     * (spend, clicks, sold, sales, active) from that source and the row follows.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pinterestRows(): array
    {
        return [$this->metricRow('Pinterest Ads')];
    }

    /**
     * TikTok 1 Website row, linked to /tiktok-1-website. That page is still a blank placeholder with no
     * data source, so every figure reads 0 until it has one; fill the row from there when it does.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tiktok1WebsiteRows(): array
    {
        return [$this->metricRow('TikTok 1 Website')];
    }

    /**
     * ChatGPT Ads row, linked to /chatgpt-ads: last-30-day spend and clicks from the OpenAI Advertiser API
     * (same call as the page header). The API reports no orders or sales, so Sold / Sales stay 0.
     * Cached 10 minutes so the dashboard doesn't hit the API on every refresh; any failure reads as 0.
     *
     * @return array<int, array<string, mixed>>
     */
    private function chatgptRows(): array
    {
        try {
            $ads = app(\App\Services\OpenAiAdsService::class);
            if (! $ads->isConfigured()) {
                return [$this->metricRow('ChatGPT Ads')];
            }

            $totals = \Illuminate\Support\Facades\Cache::remember('chatgpt_ads:dashboard_l30', now()->addMinutes(10), function () use ($ads) {
                $spend = 0.0;
                $clicks = 0;
                $active = 0;
                foreach ($ads->campaignInsights(30) as $r) {
                    $spend += (float) ($r['campaign_spend'] ?? $r['spend'] ?? 0);
                    $clicks += (int) ($r['campaign_clicks'] ?? $r['clicks'] ?? 0);
                    if (stripos((string) ($r['campaign_status'] ?? $r['status'] ?? ''), 'ACTIVE') !== false) {
                        $active++;
                    }
                }

                return ['spend' => $spend, 'clicks' => $clicks, 'active' => $active];
            });

            return [$this->metricRow('ChatGPT Ads', (object) $totals)];
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster ChatGPT Ads metrics failed: ' . $e->getMessage());

            return [$this->metricRow('ChatGPT Ads')];
        }
    }

    /** @return array<int, array<string, mixed>> the TikTok 2 row (empty when this page hides it) */
    private function tiktok2Rows(): array
    {
        return $this->showsTiktok2() ? [$this->tiktok2VideoAdsMetrics()] : [];
    }

    /**
     * TikTok 2 (second TikTok shop) L30 totals from the /tiktok2-dashboard campaign table.
     * Campaign rows carry cost, orders and gross revenue but no clicks (TikTok 2 has no per-video
     * report), so Clicks stays 0. Anything missing (no table / no rows yet) shows as 0.
     */
    private function tiktok2VideoAdsMetrics(): array
    {
        try {
            $campaigns = \App\Services\TikTok2GmvMaxCampaignStore::rows('L30');
            if ($campaigns !== []) {
                $row = (object) [
                    'spend'  => array_sum(array_map(fn ($c) => (float) ($c['cost'] ?? 0), $campaigns)),
                    'clicks' => 0,
                    'sold'   => array_sum(array_map(fn ($c) => (int) ($c['sku_orders'] ?? 0), $campaigns)),
                    'sales'  => array_sum(array_map(fn ($c) => (float) ($c['gross_revenue'] ?? 0), $campaigns)),
                    'active' => count(array_filter(
                        $campaigns,
                        fn ($c) => stripos((string) ($c['status'] ?? ''), 'ENABLE') !== false
                    )),
                ];

                return $this->metricRow('TikTok 2 Video Ads', $row);
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster TikTok 2 dashboard metrics failed: ' . $e->getMessage());
        }

        return $this->metricRow('TikTok 2 Video Ads');
    }

    /**
     * TikTok Video Ads totals from /tiktok-video-ads.
     * Uses the latest Pacific-day snapshot of merged campaign metrics
     * (same numbers the TikTok page badges reflect after sheet upload).
     */
    private function tiktokVideoAdsMetrics(): array
    {
        // Primary source: the /tiktok-dashboard (Tiktok 1 shop GMV) L30 campaign
        // table, so this row matches that page. Campaign rows carry cost,
        // orders and gross revenue but no clicks, so Clicks is the sum of the
        // per-video (creative) clicks the dashboard syncs. That covers only
        // part of the spend, so Clicks is understated and CVR reads high.
        try {
            $campaigns = \App\Services\TikTokGmvMaxCampaignStore::rows('L30');
            if ($campaigns !== []) {
                $clicks = 0;
                try {
                    foreach (\App\Services\TikTokGmvMaxCreativeStore::rows('L30') as $creative) {
                        $clicks += (int) ($creative['clicks'] ?? 0);
                    }
                } catch (\Throwable) {
                    $clicks = 0;
                }
                $row = (object) [
                    'spend'  => array_sum(array_map(fn ($c) => (float) ($c['cost'] ?? 0), $campaigns)),
                    'clicks' => $clicks,
                    'sold'   => array_sum(array_map(fn ($c) => (int) ($c['sku_orders'] ?? 0), $campaigns)),
                    'sales'  => array_sum(array_map(fn ($c) => (float) ($c['gross_revenue'] ?? 0), $campaigns)),
                    'active' => count(array_filter(
                        $campaigns,
                        fn ($c) => stripos((string) ($c['status'] ?? ''), 'ENABLE') !== false
                    )),
                ];

                return $this->metricRow('TikTok Video Ads', $row);
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster TikTok dashboard metrics failed: ' . $e->getMessage());
        }

        try {
            if (! Schema::hasTable('tiktok_campaign_metric_snapshots')) {
                return $this->metricRow('TikTok Video Ads');
            }

            $latestDate = DB::table('tiktok_campaign_metric_snapshots')->max('snapshot_date');
            if ($latestDate === null || $latestDate === '') {
                return $this->metricRow('TikTok Video Ads');
            }

            $row = DB::table('tiktok_campaign_metric_snapshots')
                ->where('snapshot_date', $latestDate)
                ->selectRaw('COALESCE(SUM(spend), 0) as spend')
                ->selectRaw('COALESCE(SUM(clk), 0) as clicks')
                ->selectRaw('COALESCE(SUM(sold), 0) as sold')
                ->selectRaw('COALESCE(SUM(sales), 0) as sales')
                ->selectRaw('COUNT(DISTINCT campaign_id) as active')
                ->first();

            return $this->metricRow('TikTok Video Ads', $row);
        } catch (\Throwable) {
            return $this->metricRow('TikTok Video Ads');
        }
    }

    /**
     * Shared L30 totals query for Google Ads sub-channels:
     *   shopping — excludes SEARCH and YT (matches /google/shopping/google-shopping)
     *   serp     — SEARCH-named campaigns only
     *   youtube  — names ending with " YT"
     */
    private function googleAdsChannelMetrics(string $label, string $scope): array
    {
        if ($scope === 'shopping') {
            try {
                return $this->googleShoppingL30AllMetrics($label);
            } catch (\Throwable $e) {
                \Log::warning('ShopifyAdsMaster Google Shopping L30 All failed, using fallback: ' . $e->getMessage());
            }
        }

        try {
            $bounds = $this->googleShoppingDateBoundaries();

            $campaigns = DB::table('google_ads_campaigns')
                ->whereNotNull('campaign_id')
                ->selectRaw('campaign_id')
                ->selectRaw('SUM(metrics_cost_micros) / 1000000 as spend')
                ->selectRaw('SUM(metrics_clicks) as clicks')
                ->selectRaw(
                    $scope === 'youtube'
                        ? 'CASE WHEN COALESCE(SUM(ga4_actual_sold_units), 0) > 0 THEN COALESCE(SUM(ga4_actual_sold_units), 0) ELSE COALESCE(SUM(ga4_sold_units), 0) END as sold'
                        : 'SUM(ga4_actual_sold_units) as sold'
                )
                ->selectRaw(
                    $scope === 'youtube'
                        ? 'CASE WHEN COALESCE(SUM(ga4_actual_revenue), 0) > 0 THEN COALESCE(SUM(ga4_actual_revenue), 0) ELSE COALESCE(SUM(ga4_ad_sales), 0) END as sales'
                        : 'COALESCE(SUM(ga4_actual_revenue), 0) as sales'
                )
                ->selectRaw('MAX(campaign_name) as campaign_name')
                ->groupBy('campaign_id');

            if ($bounds !== null) {
                $campaigns->whereNotNull('date')
                    ->whereBetween('date', [$bounds['start'], $bounds['end']]);
            }

            if ($scope === 'shopping') {
                $campaigns->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% SEARCH%'])
                    ->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% YT']);
            } elseif ($scope === 'serp') {
                $campaigns->whereRaw('UPPER(campaign_name) LIKE ?', ['% SEARCH%']);
            } elseif ($scope === 'youtube') {
                $campaigns->whereRaw('UPPER(campaign_name) LIKE ?', ['% YT']);
            }

            if ($scope === 'youtube') {
                $spend = 0.0;
                $clicks = 0.0;
                $sold = 0.0;
                $sales = 0.0;
                foreach ($campaigns->get() as $c) {
                    $spend += (float) ($c->spend ?? 0);
                    $clicks += (float) ($c->clicks ?? 0);
                    $cSold = (float) ($c->sold ?? 0);
                    $sold += $cSold;
                    $sales += GoogleYoutubeCampaignSales::lift((float) ($c->sales ?? 0), $cSold, (string) ($c->campaign_name ?? ''));
                }
                $row = (object) [
                    'spend' => $spend,
                    'clicks' => $clicks,
                    'sold' => $sold,
                    'sales' => $sales,
                ];
            } else {
                $row = DB::query()
                    ->fromSub($campaigns, 'campaigns')
                    ->selectRaw('COALESCE(SUM(spend), 0) as spend')
                    ->selectRaw('COALESCE(SUM(clicks), 0) as clicks')
                    ->selectRaw('COALESCE(SUM(sold), 0) as sold')
                    ->selectRaw('COALESCE(SUM(sales), 0) as sales')
                    ->first();
            }

            if ($row !== null) {
                $row->active = $this->googleAdsActiveCount($scope, $bounds);
            }

            $metrics = $this->metricRow($label, $row);

            // Match the Google Shopping page: CLICKS / CVR% / ACOS% come from
            // the Enabled campaigns, SPEND / SOLD / SALES from all of them.
            if ($scope === 'shopping') {
                $en = $this->googleAdsEnabledTotals($scope, $bounds);
                $metrics['clicks'] = (int) round($en['clicks']);
                $metrics['cvr'] = $en['clicks'] > 0 ? round(($en['sold'] / $en['clicks']) * 100, 1) : 0;
                $metrics['acos'] = $en['sales'] > 0
                    ? round(($en['spend'] / $en['sales']) * 100, 0)
                    : ($en['spend'] > 0 ? 100 : 0);
            }

            return $metrics;
        } catch (\Throwable) {
            return $this->metricRow($label);
        }
    }

    /**
     * Google Shopping row = the "L30 ALL" block on /google/shopping/google-shopping: the last 30 completed
     * US days of ENABLED + PAUSED campaigns. The totals and the CVR% / ACOS% come from that page's own
     * controller, so this cell and its chart cannot drift from the tiles on the page.
     */
    private function googleShoppingL30AllMetrics(string $label): array
    {
        $page = app(\App\Http\Controllers\Campaigns\GoogleShoppingCampaignsController::class);
        $end = $page->badgeChartCompletedEndDate();
        $w = $page->l30AllWindow($page->l30AllDaily($end->copy()->subDays(29), $end), $end);

        $row = (object) [
            'spend' => $w['spend'],
            'clicks' => $w['clicks'],
            'sold' => $w['sold'],
            'sales' => $w['sales'],
            'active' => $this->googleAdsActiveCount('shopping', $this->googleShoppingDateBoundaries()),
        ];

        $metrics = $this->metricRow($label, $row);
        $metrics['cvr'] = $w['cvr'];
        $metrics['acos'] = $w['acos'];

        return $metrics;
    }

    /**
     * Chart history for Google Shopping: one rolling L30 All window per day (enabled + paused campaigns),
     * the same series the L30 ALL tiles show on the Google Shopping page.
     *
     * @param  array<int, string>  $labels
     * @param  array<string, array<string, array<string, float>>>  $byChannel
     * @param  array<string, bool>  $refreshedSold
     */
    private function writeL30AllShoppingHistory(array $labels, array &$byChannel, array &$refreshedSold): void
    {
        $channel = 'Google Shopping';
        $page = app(\App\Http\Controllers\Campaigns\GoogleShoppingCampaignsController::class);
        $googleEnd = $this->completedCaliforniaChartEnd()->toDateString();
        $lastDay = min($labels[array_key_last($labels)], $googleEnd);
        $from = Carbon::parse($labels[0], self::SNAPSHOT_TIMEZONE)->subDays(29)->startOfDay();
        $to = Carbon::parse($lastDay, self::SNAPSHOT_TIMEZONE)->startOfDay();
        if ($to->lt($from)) {
            return;
        }

        $daily = $page->l30AllDaily($from, $to);
        $active = $this->googleActiveByDate('shopping', $from->toDateString(), $lastDay);

        foreach ($labels as $day) {
            if ($day > $googleEnd) {
                continue;
            }
            $w = $page->l30AllWindow($daily, Carbon::parse($day, self::SNAPSHOT_TIMEZONE)->startOfDay());
            if ($w['days'] === 0) {
                continue;
            }
            $measures = [
                'spend' => $w['spend'],
                'clicks' => $w['clicks'],
                'sold' => $w['sold'],
                'sales' => $w['sales'],
                'active' => $this->activeOnOrBefore($active, $day),
            ];
            $this->ratioOverrides[$channel][$day] = ['cvr' => $w['cvr'], 'acos' => $w['acos']];
            if ($this->refreshSoldSales($byChannel, $channel, $day, $measures, $refreshedSold, true)) {
                continue;
            }
            $this->putHistoryDay($byChannel, $channel, $day, $measures);
        }
    }

    /**
     * Count ACTIVE (campaign_status = ENABLED on the latest date row) Google Ads campaigns
     * in the same window + name scope as {@see googleAdsChannelMetrics()} — matches the
     * ACTIVE badge on the /google/shopping/* grids.
     *
     * @param  array{start: string, end: string}|null  $bounds
     */
    private function googleAdsActiveCount(string $scope, ?array $bounds): int
    {
        return count($this->googleAdsEnabledCampaignIds($scope, $bounds));
    }

    /**
     * Campaign ids whose latest row is ENABLED — the rows the Google grid shows
     * with its default "Sts = Enabled" filter.
     *
     * @param  array{start: string, end: string}|null  $bounds
     * @return list<string>
     */
    private function googleAdsEnabledCampaignIds(string $scope, ?array $bounds): array
    {
        $latest = DB::table('google_ads_campaigns')
            ->whereNotNull('campaign_id')
            ->selectRaw('campaign_id, MAX(`date`) as max_d')
            ->groupBy('campaign_id');

        if ($bounds !== null) {
            // Same rows as the Google grid: the 30-day window, plus every
            // PARENT campaign's latest row ever (the grid always lists them).
            $latest->whereNotNull('date')->where(function ($q) use ($bounds) {
                $q->whereBetween('date', [$bounds['start'], $bounds['end']])
                    ->orWhereRaw('UPPER(campaign_name) LIKE ?', ['PARENT %']);
            });
        }
        if ($scope === 'shopping') {
            $latest->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% SEARCH%'])
                ->whereRaw('UPPER(campaign_name) NOT LIKE ?', ['% YT']);
        } elseif ($scope === 'serp') {
            $latest->whereRaw('UPPER(campaign_name) LIKE ?', ['% SEARCH%']);
        } elseif ($scope === 'youtube') {
            $latest->whereRaw('UPPER(campaign_name) LIKE ?', ['% YT']);
        }

        return DB::table('google_ads_campaigns as g')
            ->joinSub($latest, 'l', function ($j) {
                $j->on('g.campaign_id', '=', 'l.campaign_id')
                    ->on('g.date', '=', 'l.max_d');
            })
            ->whereRaw('UPPER(TRIM(COALESCE(g.campaign_status, ""))) = ?', ['ENABLED'])
            ->distinct()
            ->pluck('g.campaign_id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /**
     * L30 totals of the ENABLED campaigns only. The Google Shopping page's CLICKS,
     * CVR% and ACOS% tiles are computed from the rows its default Sts = Enabled
     * filter shows, while its SPEND / SOLD / SALES tiles cover every campaign.
     *
     * @param  array{start: string, end: string}|null  $bounds
     * @return array{spend: float, clicks: float, sold: float, sales: float}
     */
    private function googleAdsEnabledTotals(string $scope, ?array $bounds): array
    {
        $ids = $this->googleAdsEnabledCampaignIds($scope, $bounds);
        $out = ['spend' => 0.0, 'clicks' => 0.0, 'sold' => 0.0, 'sales' => 0.0];
        if ($ids === []) {
            return $out;
        }

        foreach (array_chunk($ids, 1000) as $chunk) {
            $q = DB::table('google_ads_campaigns')
                ->whereIn('campaign_id', $chunk)
                ->selectRaw('COALESCE(SUM(metrics_cost_micros), 0) / 1000000 as spend')
                ->selectRaw('COALESCE(SUM(metrics_clicks), 0) as clicks')
                ->selectRaw('COALESCE(SUM(ga4_actual_sold_units), 0) as sold')
                ->selectRaw('COALESCE(SUM(ga4_actual_revenue), 0) as sales');
            if ($bounds !== null) {
                $q->whereNotNull('date')->whereBetween('date', [$bounds['start'], $bounds['end']]);
            }
            $r = $q->first();
            $out['spend'] += (float) ($r->spend ?? 0);
            $out['clicks'] += (float) ($r->clicks ?? 0);
            $out['sold'] += (float) ($r->sold ?? 0);
            $out['sales'] += (float) ($r->sales ?? 0);
        }

        return $out;
    }

    /**
     * Typed Meta sub-rows for Facebook and Instagram.
     *
     * The original four lenses keep their short labels and source keys so
     * existing snapshots stay attached. When `$includeSheetTypes` is true,
     * every other ad type from the Facebook sheet — Music Store, Music School,
     * Wholesale, Dropship, and any type later saved in facebook_ad_types — is
     * appended. Instagram stays on the original four only.
     *
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private function metaAdTypeLenses(string $sourcePrefix, bool $includeSheetTypes = true): array
    {
        $known = [
            'GROUP VIDEO' => ['G Video', $sourcePrefix.'_g_video'],
            'GROUP CAROUSAL' => ['G Carousal', $sourcePrefix.'_g_carousal'],
            'PARENT VIDEO' => ['P Video', $sourcePrefix.'_p_video'],
            'PARENT CAROUSAL' => ['P Carousal', $sourcePrefix.'_p_carousal'],
        ];

        $out = [];
        foreach ($known as $adType => [$label, $source]) {
            $out[] = [$label, $source, [$adType]];
        }

        if (! $includeSheetTypes) {
            return $out;
        }

        $covered = array_fill_keys(array_keys($known), true);
        try {
            $types = FacebookAllAdsSheet::allAdTypes();
        } catch (\Throwable $e) {
            $types = [];
        }

        foreach ($types as $adType) {
            $key = mb_strtoupper(trim((string) $adType));
            if ($key === '' || isset($covered[$key])) {
                continue;
            }
            $covered[$key] = true;
            $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', $key));
            $slug = trim($slug, '_');
            if ($slug === '') {
                continue;
            }
            $out[] = [mb_convert_case(mb_strtolower($key), MB_CASE_TITLE, 'UTF-8'), $sourcePrefix.'_'.$slug, [$key]];
        }

        return $out;
    }

    /** Page for a Meta ad type that has its own sheet. Null keeps the existing channel link. */
    private function metaAdTypePageUrl(string $adType): ?string
    {
        return match (mb_strtoupper(trim($adType))) {
            'MUSIC STORE' => route('music.store.ads.sheet'),
            'MUSIC SCHOOL' => route('music.school.ads.sheet'),
            'GROUP VIDEO', 'GROUP CAROUSAL', 'PARENT VIDEO', 'PARENT CAROUSAL' => null,
            default => route('facebook.all.ads.sheet'),
        };
    }

    /**
     * Totals for one Meta channel lens (CH = FB → /facebook-ads,
     * CH = Insta → /instagram-ads). Mirrors the merged view but lensed to
     * the campaigns tagged with $chCode, so each row matches its page.
     *
     * When `$adTypeList` is non-null, additionally lenses to campaigns whose
     * `ad_type` is in the list — used to back the typed sub-rows
     * (e.g. "Facebook · G Video" = CH=FB ∧ ad_type='GROUP VIDEO').
     *
     * `$isSubRow=true` flags the row so the frontend can skip it in the
     * rolled-up "All channels" badges (sub-rows are subsets of their parent).
     *
     * @param  list<string>|null  $adTypeList
     */
    /**
     * @param  bool  $activeOnly  When true, only Active campaigns contribute to
     *                            spend / clicks / sold / sales (matches /facebook-ads
     *                            default Status filter).
     */
    /**
     * "Facebook" row on the master = every campaign on /facebook-all-ads-sheet
     * (Facebook + Instagram together), so its tiles match that page. Spend /
     * sold / sales cover all campaigns; clicks, CVR and ACOS come from active
     * campaigns only (the sheet's default Stat = active), same as Google Shopping.
     */
    private function metaAllChannelsMetrics(string $label): array
    {
        $all = $this->metaChannelMetrics($label, null);
        $act = $this->metaChannelMetrics($label, null, null, false, true);

        $all['clicks'] = $act['clicks'];
        $all['cvr']    = $act['clicks'] > 0 ? round(($act['sold'] / $act['clicks']) * 100, 1) : 0;
        $all['acos']   = $act['sales'] > 0
            ? round(($act['spend'] / $act['sales']) * 100, 0)
            : ($act['spend'] > 0 ? 100 : 0);

        return $all;
    }

    private function metaChannelMetrics(string $label, ?string $chCode, ?array $adTypeList = null, bool $isSubRow = false, bool $activeOnly = false, ?string $b2b = null): array
    {
        try {
            $ctx = $this->loadFacebookContext();
            if (empty($ctx['baseCids'])) {
                return $this->metricRow($label, null, $isSubRow);
            }

            $spend  = 0.0;
            $clicks = 0.0;
            $sold   = 0.0;
            $sales  = 0.0;
            $active = 0;

            foreach ($ctx['baseCids'] as $cid => $_) {
                if ($chCode !== null && ($ctx['chMap'][$cid] ?? null) !== $chCode) {
                    continue;
                }
                if ($adTypeList !== null) {
                    $at = mb_strtoupper(trim((string) ($ctx['adTypeMap'][$cid] ?? '')));
                    $wanted = array_map(
                        fn ($type) => mb_strtoupper(trim((string) $type)),
                        $adTypeList
                    );
                    if ($at === '' || ! in_array($at, $wanted, true)) {
                        continue;
                    }
                }
                if ($b2b !== null) {
                    $tag = mb_strtoupper(trim((string) ($ctx['b2bMap'][$cid] ?? '')));
                    if ($tag === '' || $tag !== mb_strtoupper(trim($b2b))) {
                        continue;
                    }
                }
                $isActive = ! empty($ctx['activeCids'][$cid]);
                if ($activeOnly && ! $isActive) {
                    continue;
                }
                if (isset($ctx['spendByCid'][$cid])) {
                    $spend  += $ctx['spendByCid'][$cid]['spend'];
                    $clicks += $ctx['spendByCid'][$cid]['clicks'];
                }
                if (isset($ctx['salesByCid'][$cid])) {
                    $sold  += $ctx['salesByCid'][$cid]['sold'];
                    $sales += $ctx['salesByCid'][$cid]['sales'];
                }
                if ($isActive) {
                    $active++;
                }
            }

            return $this->metricRow($label, (object) compact('spend', 'clicks', 'sold', 'sales', 'active'), $isSubRow);
        } catch (\Throwable) {
            return $this->metricRow($label, null, $isSubRow);
        }
    }

    /**
     * Build all per-CID lookups for the latest Meta sheet in one shot, so the
     * 10 metaChannelMetrics() calls (2 parents + 8 typed sub-rows) reuse a
     * single read of the spend/sales batches.
     *
     * @return array{
     *     baseCids: array<string,bool>,
     *     nameToCid: array<string,string>,
     *     chMap: array<string,string>,
     *     adTypeMap: array<string,string>,
     *     spendByCid: array<string, array{spend: float, clicks: float}>,
     *     salesByCid: array<string, array{sold: float, sales: float}>
     * }
     */
    private function loadFacebookContext(): array
    {
        if ($this->cachedFbContext !== null) {
            return $this->cachedFbContext;
        }

        $empty = [
            'baseCids'   => [],
            'nameToCid'  => [],
            'chMap'      => [],
            'adTypeMap'  => [],
            'b2bMap'     => [],
            'spendByCid' => [],
            'salesByCid' => [],
            'activeCids' => [],
        ];

        $latestBatches = $this->facebookLatestBatchPerType();
        if (empty($latestBatches)) {
            return $this->cachedFbContext = $empty;
        }

        // API-only, same as /facebook-all-ads-sheet: the campaign list is the one built
        // from the Meta API (facebook:sync-sheet-campaigns); the old Spend / Sales
        // uploads are never read. Spend / Clicks / Status come from meta_insights_daily
        // and Sales / Orders from live Shopify (below).
        if (! isset($latestBatches['campaign'])) {
            return $this->cachedFbContext = $empty;
        }

        [$baseCids, $nameToCid] = $this->facebookBuildBaseCids($latestBatches['campaign']);

        $spendByCid = [];
        $activeCids = [];
        $salesByCid = [];

        // Live data: Spend / Clicks / Status from the synced Meta API tables, Sales /
        // Orders from live Shopify (same sources and rounding as the sheet).
        try {
            $sheet     = app(\App\Http\Controllers\FacebookAllAdsSheetController::class);
            $liveCids  = array_values(array_filter(
                array_map('strval', array_keys($baseCids)),
                fn ($c) => preg_match('/^\d{6,}$/', $c) === 1
            ));

            $liveMeta = $liveCids ? $sheet->liveMetaCampaignStats($liveCids) : null;
            if ($liveMeta !== null) {
                foreach ($liveMeta as $cid => $lm) {
                    $cid = (string) $cid;
                    if (! isset($baseCids[$cid])) {
                        continue;
                    }
                    $spendByCid[$cid] = [
                        // round() per-campaign mirrors the sheet's usd_int formatter.
                        'spend'  => round((float) $lm['spend']),
                        'clicks' => (float) $lm['clk'],
                    ];
                    if (($lm['status'] ?? null) === 'active') {
                        $activeCids[$cid] = true;
                    } else {
                        unset($activeCids[$cid]);
                    }
                }
            }

            $liveShopify = $liveCids ? $sheet->liveShopifyCampaignStats(30) : null;
            if ($liveShopify !== null) {
                foreach ($liveCids as $cid) {
                    $ls = $liveShopify[$cid] ?? ['sales' => 0.0, 'orders' => 0];
                    $salesByCid[$cid] = [
                        'sold'  => (float) $ls['orders'],
                        'sales' => round((float) $ls['sales']),
                    ];
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ShopifyAdsMaster live Meta/Shopify overlay failed: ' . $e->getMessage());
        }

        return $this->cachedFbContext = [
            'baseCids'   => $baseCids,
            'nameToCid'  => $nameToCid,
            'chMap'      => $this->facebookChMap(),
            'adTypeMap'  => $this->facebookAdTypeMap(),
            'b2bMap'     => $this->facebookB2bMap(),
            'spendByCid' => $spendByCid,
            'salesByCid' => $salesByCid,
            'activeCids' => $activeCids,
        ];
    }

    /**
     * Build a `Campaign ID → ad_type` map (latest tag wins per CID). Mirrors
     * {@see facebookChMap()} so typed sub-rows can be lensed without re-reading
     * the sheet for every (channel, ad_type) combination.
     *
     * @return array<string, string>
     */
    private function facebookAdTypeMap(): array
    {
        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('ad_type')
            ->where('ad_type', '!=', '')
            ->orderByDesc('id')
            ->get(['ad_type', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd  = array_filter(
                (array) ($r->row_data ?? []),
                fn ($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid = $this->facebookFindCampaignId($rd);
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->ad_type;
            }
        }

        return $map;
    }

    /**
     * Campaign ID → B2B / B2C tag from the Facebook sheet. Latest row wins.
     * Uses the same resolution as the sheet dropdown (saved value, sheet
     * column, or a single B2B / B2C token in the campaign name).
     *
     * @return array<string, string>
     */
    private function facebookB2bMap(): array
    {
        if (! Schema::hasColumn('facebook_all_ads_sheet', 'b2b_b2c')) {
            return [];
        }

        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('b2b_b2c')
            ->where('b2b_b2c', '!=', '')
            ->orderByDesc('id')
            ->get(['b2b_b2c', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd = array_filter(
                (array) ($r->row_data ?? []),
                fn ($_, $k) => ! str_starts_with((string) $k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid = $this->facebookFindCampaignId($rd);
            if ($cid === null || $cid === '' || isset($map[$cid])) {
                continue;
            }
            $tag = FacebookAllAdsSheet::resolveB2bB2c($r->b2b_b2c, $rd);
            if ($tag) {
                $map[$cid] = $tag;
            }
        }

        return $map;
    }

    /**
     * Every saved B2B / B2C option, including B2B and B2C when none are tagged yet.
     *
     * @return list<string>
     */
    private function facebookB2bOptionNames(): array
    {
        try {
            return FacebookB2bB2cOption::options();
        } catch (\Throwable) {
            return FacebookB2bB2cOption::BUILTIN;
        }
    }

    /**
     * Advertisement-dashboard children: "Shopify · Facebook · B2B".
     * Always present, same as Music School and the other Facebook type rows.
     *
     * @return list<array<string, mixed>>
     */
    private function facebookB2bAdvertisementChildren(string $parentLabel, string $chCode): array
    {
        $sep = self::SUBROW_SEPARATOR;
        $rows = [];
        foreach ($this->facebookB2bOptionNames() as $tag) {
            $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', $tag));
            $slug = trim($slug, '_');
            if ($slug === '') {
                continue;
            }
            $metrics = $this->metaChannelMetrics($parentLabel.$sep.$tag, $chCode, null, true, false, $tag);
            $rows[] = self::advertisementMasterMetricRow(
                'Shopify'.$sep.$parentLabel.$sep.$tag,
                'shopify_'.strtolower($parentLabel).'_biz_'.$slug,
                (object) $metrics,
                true
            );
        }

        return $rows;
    }

    /**
     * Load all rows from the base batch, return:
     *   [0] array<string, true>  $baseCids   — campaign IDs present in the base batch
     *   [1] array<string, string> $nameToCid  — lowercase campaign name → campaign ID
     *
     * Mirrors buildNameToCidLookup() + the CID-collection loop in getMergedView().
     *
     * @return array{array<string,true>, array<string,string>}
     */
    private function facebookBuildBaseCids(string $baseBatchId): array
    {
        $rows = FacebookAllAdsSheet::query()
            ->where('import_batch_id', $baseBatchId)
            ->get(['row_data']);

        $baseCids  = [];
        $nameToCid = [];

        foreach ($rows as $r) {
            $rd      = array_filter((array) ($r->row_data ?? []), fn ($_, $k) => ! str_starts_with($k, '__'), ARRAY_FILTER_USE_BOTH);
            $cid     = $this->facebookFindCampaignId($rd);
            if ($cid === null || $cid === '') {
                continue;
            }
            $baseCids[$cid] = true;
            $name = $rd['Campaign name'] ?? null;
            if (is_string($name) && trim($name) !== '') {
                $key = mb_strtolower(trim($name));
                if (! isset($nameToCid[$key])) {
                    $nameToCid[$key] = $cid;
                }
            }
        }

        return [$baseCids, $nameToCid];
    }

    /**
     * Build a `Campaign ID → ch` map (latest CH tag wins per campaign).
     * Mirrors FacebookAllAdsSheetController::buildChCarryMap() so the
     * Facebook row here can be lensed to the /facebook-ads channel (CH = FB).
     *
     * @return array<string, string>
     */
    /**
     * History uses the same campaign set as the live Facebook row: every
     * campaign on the Meta sheet, including rows whose CH tag is blank.
     * Instagram-tagged campaigns stay on the Instagram reference row.
     *
     * @param  array<string, string>  $chMap
     * @param  array<string, bool>  $baseCids
     */
    private function metaHistoryParent(string $cid, array $chMap, array $baseCids): ?string
    {
        $code = $chMap[$cid] ?? null;
        if ($baseCids !== []) {
            if (empty($baseCids[$cid])) {
                return null;
            }
        } elseif ($code !== 'FB' && $code !== 'Insta') {
            return null;
        }

        return $code === 'Insta' ? 'Instagram' : 'Facebook';
    }

    private function facebookChMap(): array
    {
        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('ch')
            ->where('ch', '!=', '')
            ->orderByDesc('id')
            ->get(['ch', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd  = array_filter(
                (array) ($r->row_data ?? []),
                fn ($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid = $this->facebookFindCampaignId($rd);
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->ch;
            }
        }

        return $map;
    }

    /**
     * Mirrors FacebookAllAdsSheetController::findCampaignId().
     * Looks for Campaign ID / Campaign ID / campaign_id / Campaign activities column.
     */
    private function facebookFindCampaignId(array $rowData): ?string
    {
        foreach ($rowData as $key => $value) {
            $k = trim((string) $key);
            if (preg_match('/^campaign[\s_]?id$/i', $k)
                || preg_match('/^campaign\s+activities$/i', $k)
                || preg_match('/^marketing\s+campaign$/i', $k)) {
                $clean = trim((string) $value);
                if ($clean === '') {
                    continue;
                }
                $low = mb_strtolower($clean);
                if ($low === '(no name)' || $low === '{{campaign_name}}') {
                    continue;
                }

                return $clean;
            }
        }

        return null;
    }

    /**
     * Mirrors FacebookAllAdsSheetController::latestBatchPerType() exactly,
     * including the legacy-batch fallback that sniffs type from headers.
     *
     * @return array<string, string>
     */
    private function facebookLatestBatchPerType(): array
    {
        $batches = FacebookAllAdsSheet::query()
            ->select('import_batch_id', DB::raw('MIN(id) as first_id'))
            ->groupBy('import_batch_id')
            ->orderByDesc(DB::raw('MIN(id)'))
            ->limit(50)
            ->get();

        if ($batches->isEmpty()) {
            return [];
        }

        $firstIds  = $batches->pluck('first_id')->all();
        $firstRows = FacebookAllAdsSheet::whereIn('id', $firstIds)->pluck('row_data', 'id');

        $allowed = ['campaign', 'spend', 'sales'];
        $result  = [];

        foreach ($batches as $b) {
            $rd = $firstRows[$b->first_id] ?? null;
            if (! is_array($rd)) {
                continue;
            }

            $type = $rd['__upload_type'] ?? null;

            // Legacy batches uploaded before __upload_type was tagged:
            // sniff the format from the header keys (mirrors detectFormat()).
            if (! $type) {
                $headers = array_keys(array_filter(
                    $rd,
                    fn ($_, $k) => ! str_starts_with($k, '__'),
                    ARRAY_FILTER_USE_BOTH
                ));
                $type = $this->detectFacebookFormat($headers);
            }

            if ($type && in_array($type, $allowed, true) && ! isset($result[$type])) {
                $result[$type] = $b->import_batch_id;
            }
        }

        return $result;
    }

    /**
     * Mirrors FacebookAllAdsSheetController::detectFormat().
     * Infers the upload type from the column headers of a legacy batch.
     */
    private function detectFacebookFormat(array $headers): ?string
    {
        $joined = mb_strtolower(implode('|', $headers));

        if (mb_strpos($joined, 'campaign activities') !== false
            && mb_strpos($joined, 'sessions') !== false) {
            return 'sales';
        }
        if (mb_strpos($joined, 'amount spent') !== false
            || mb_strpos($joined, 'impressions') !== false
            || preg_match('/(^|\|)spend(\||$)/', $joined)) {
            return 'spend';
        }
        if (mb_strpos($joined, 'campaign id') !== false
            || mb_strpos($joined, 'campaign_id') !== false) {
            return 'campaign';
        }

        return null;
    }

    private function googleShoppingDateBoundaries(): ?array
    {
        $maxDate = DB::table('google_ads_campaigns')->whereNotNull('date')->max('date');
        if ($maxDate === null || $maxDate === '') {
            return null;
        }

        $end = Carbon::parse($maxDate)->startOfDay();
        $start = $end->copy()->subDays(29);

        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
        ];
    }

    private function metricRow(string $channel, ?object $row = null, bool $isSubRow = false): array
    {
        $spend = (float) ($row->spend ?? 0);
        $clicks = (float) ($row->clicks ?? 0);
        $sold = (float) ($row->sold ?? 0);
        $sales = (float) ($row->sales ?? 0);

        return [
            'channel' => $channel,
            'spend' => round($spend, 2),
            'clicks' => (int) round($clicks),
            'sold' => (int) round($sold),
            'sales' => round($sales, 2),
            'cvr' => $clicks > 0 ? round(($sold / $clicks) * 100, 1) : 0,
            // mirrors acosPct(): spend>0 & sales==0 → 100, both 0 → 0
            'acos' => $sales > 0
                ? round(($spend / $sales) * 100, 0)
                : ($spend > 0 ? 100 : 0),
            // tcos (Spend / S Sales) is filled in by data() once the
            // store-level net-sales figure is known.
            'tcos' => 0,
            'active' => (int) ($row->active ?? 0),
            // Sub-rows are typed slices of a parent channel (e.g.
            // "Facebook · G Video" is a subset of "Facebook"). Frontend
            // skips them when summing the rolled-up "All channels" badges.
            'is_sub_row' => $isSubRow,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function advertisementMasterMetricRow(string $channel, string $source, ?object $row, bool $isSubRow = false): array
    {
        $spend = (float) ($row->spend ?? 0);
        $clicks = (float) ($row->clicks ?? 0);
        $sold = (float) ($row->sold ?? 0);
        $sales = (float) ($row->sales ?? 0);

        return [
            'channel'     => $channel,
            'source'      => $source,
            'spend'       => round($spend, 2),
            'clicks'      => (int) round($clicks),
            'sold'        => (int) round($sold),
            'sales'       => round($sales, 2),
            'cvr'         => $clicks > 0 ? round(($sold / $clicks) * 100, 1) : 0,
            'acos'        => $sales > 0
                ? round(($spend / $sales) * 100, 0)
                : ($spend > 0 ? 100 : 0),
            'tcos'        => 0,
            'active'      => (int) ($row->active ?? 0),
            'is_sub_row'  => $isSubRow,
            'marketplace' => 'shopify',
        ];
    }

    private function parseMetricValue(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        $number = preg_replace('/[^0-9.\-]/', '', (string) $value);

        return is_numeric($number) ? (float) $number : 0;
    }
}
