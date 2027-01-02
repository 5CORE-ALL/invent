<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\AmazonDatasheet;
use App\Models\AmazonDataView;
use App\Models\ChannelTabulatorColumnSetting;
use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\NewTemuoneBigSaleDiscount;
use App\Models\Temu2Metric;
use App\Models\Temu2Pricing;
use App\Models\Temu3Metric;
use App\Models\Temu3Pricing;
use App\Models\TikTokProduct;
use App\Models\TikTokProductTwo;
use App\Services\TikTokShopService;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\TemuAdsApiReport;
use App\Models\TemuDataView;
use App\Models\TemuListingStatus;
use App\Models\TemuLmp;
use App\Models\TemuMetric;
use App\Models\TemuOrder;
use App\Models\TemuViewData;
use App\Services\DilRuleSpriceApplyService;
use App\Services\LmpSkuGroupService;
use App\Services\Support\ChannelPushSpriceRunner;
use App\Services\Support\NewTemuoneSuggestedPriceStore;
use App\Services\TemuApiService;
use App\Services\TemuPromotionApiService;
use App\Services\TemuRecommendedPriceService;
use App\Services\TemuShopifySalesService;
use App\Support\Marketplace\TemuOneListedPrice;
use App\Support\ProductMasterTemuShip;
use App\Support\TemuGoodsIdHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class NewTemuoneController extends Controller
{
    public function __construct(protected LmpSkuGroupService $lmpSkuGroupService)
    {
    }

    /** channel_tabulator_column_settings row that holds the Recom rules (shared by all users). */
    private const RECOM_RULES_CHANNEL = 'newtemuone_recom_rules';

    /**
     * Recom rules: when a SKU meets all of them, its Recom B Prc (Temu's recommended base) is pushed as the base price.
     * A blank threshold is not checked.
     *
     * The Dil % band (Dil = OV L30 ÷ INV) is the first rule and starts at 0 to 25 %; both ends can be changed or cleared.
     *
     * Rule 2 is the Temu sales band (Temu L30 units) and starts at 0 to 0; both ends can be changed or cleared.
     *
     * @return array{min_dil: ?float, max_dil: ?float, min_sales: ?float, max_sales: ?float, min_groi: ?float, min_gprft: ?float, min_npft: ?float, min_nroi: ?float, direction: string, max_change_pct: ?float, need_inv: bool, set_sprice: bool}
     */
    public static function recomRules(): array
    {
        $rules = [
            'min_dil' => 0.0,
            'max_dil' => 25.0,
            'min_sales' => 0.0,
            'max_sales' => 0.0,
            'min_groi' => null,
            'min_gprft' => null,
            'min_npft' => null,
            'min_nroi' => null,
            'direction' => 'any',
            'max_change_pct' => null,
            'need_inv' => true,
            'set_sprice' => true,
        ];

        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::RECOM_RULES_CHANNEL)->first();
            $saved = is_array($row?->visibility) ? $row->visibility : [];
        } catch (\Throwable $e) {
            return $rules;
        }

        return self::sanitizeRecomRules($saved) + $rules;
    }

    /** @return array<string, mixed> only the keys that are present and valid */
    private static function sanitizeRecomRules(array $in): array
    {
        $out = [];
        foreach (['min_dil', 'max_dil', 'min_sales', 'max_sales', 'min_groi', 'min_gprft', 'min_npft', 'min_nroi'] as $k) {
            if (array_key_exists($k, $in)) {
                $out[$k] = (is_numeric($in[$k]) && abs((float) $in[$k]) < 100000) ? round((float) $in[$k], 2) : null;
            }
        }
        if (array_key_exists('max_change_pct', $in)) {
            $out['max_change_pct'] = (is_numeric($in['max_change_pct']) && (float) $in['max_change_pct'] >= 0 && (float) $in['max_change_pct'] < 100000)
                ? round((float) $in['max_change_pct'], 2)
                : null;
        }
        if (array_key_exists('direction', $in)) {
            $out['direction'] = in_array($in['direction'], ['any', 'lower', 'higher'], true) ? $in['direction'] : 'any';
        }
        foreach (['need_inv', 'set_sprice'] as $k) {
            if (array_key_exists($k, $in)) {
                $out[$k] = filter_var($in[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $out;
    }

    public function saveRecomRules(Request $request)
    {
        $rules = self::sanitizeRecomRules((array) $request->input('rules', [])) + self::recomRules();

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::RECOM_RULES_CHANNEL],
            ['visibility' => $rules]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /**
     * Live-refresh Temu's recommended base price for the given rows (Temu changes it through the day, the
     * scheduled job only runs 12:05–16:05 IST). Body: items:[{goods_id, sku_id}] (max 200 per call).
     * Returns prices keyed by sku_id.
     */
    public function refreshRecomPrices(Request $request, TemuRecommendedPriceService $service)
    {
        @set_time_limit(180);
        $items = array_slice((array) $request->input('items', []), 0, 200);
        $goodsIds = [];
        foreach ($items as $it) {
            $g = trim((string) ($it['goods_id'] ?? ''));
            if ($g !== '') {
                $goodsIds[$g] = true;
            }
        }
        if ($goodsIds === []) {
            return response()->json(['success' => true, 'prices' => (object) [], 'failed_batches' => 0]);
        }

        $res = $service->refreshForGoods(array_keys($goodsIds));

        return response()->json([
            'success' => $res['prices'] !== [] || $res['failed_batches'] === 0,
            'prices' => (object) $res['prices'],
            'failed_batches' => $res['failed_batches'],
            'message' => $res['last_error'],
        ]);
    }

    public function index()
    {
        return view('market-places.new_temuone_tabulator_view', [
            'newtemuoneRecomRules' => self::recomRules(),
            'temuMargin' => TemuShopifySalesService::temuMarginDecimal(),
            'temuAds' => $this->temuChannelAdsSummary(),
            'bigSaleToday' => Carbon::today()->toDateString(),
            // Auto push switch (saved per channel). Defaults to OFF until someone turns it on.
            'newtemuonePageReloadPushEnabled' => ChannelPromoPricingController::isPageReloadPushEnabled('newtemuone'),
            'newtemuonePushSpriceLive' => ChannelPushSpriceRunner::livePushAllowed(),
        ]);
    }

    /**
     * Schema::hasTable hits information_schema, which costs ~45 ms per call on this
     * database. Table existence never changes mid-request, so memoize it.
     *
     * @var array<string, bool>
     */
    private static array $tableExistsCache = [];

    private function hasTable(string $table): bool
    {
        if (array_key_exists($table, self::$tableExistsCache)) {
            return self::$tableExistsCache[$table];
        }

        try {
            $exists = (bool) Cache::remember(
                'newtemuone_has_table:'.$table,
                now()->addHours(12),
                static fn () => Schema::hasTable($table)
            );
        } catch (\Throwable $e) {
            $exists = Schema::hasTable($table);
        }

        return self::$tableExistsCache[$table] = $exists;
    }

    /**
     * Temu 1 Ads% with the same definition /channel-master uses for the Temu row:
     * L30 ad spend from temu_ads_api_reports ÷ L30 order revenue from temu_orders.
     *
     * @return array{spend: float, sales: float, percent: float, window: string}
     */
    private function temuChannelAdsSummary(): array
    {
        // index() and dataJson() both need this; the orders scan behind it is not cheap.
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }

        try {
            $cached = Cache::get('newtemuone_channel_ads_summary');
            if (is_array($cached)) {
                return $memo = $cached;
            }
        } catch (\Throwable $e) {
            // Cache unavailable — fall through and compute.
        }

        $spend = 0.0;
        $sales = 0.0;
        $window = '';

        try {
            if ($this->hasTable('temu_ads_api_reports')) {
                $spend = (float) (TemuAdsApiReport::badgeTotals('L30')['spend'] ?? 0);
            }
        } catch (\Throwable $e) {
            Log::warning('New Temu One ads spend failed: '.$e->getMessage());
        }

        try {
            [$start, $end] = TemuShopifySalesService::channelMasterL30Window();
            $window = substr((string) $start, 0, 10).' → '.substr((string) $end, 0, 10);
            $sales = (float) (TemuShopifySalesService::computeMetricsFromOrders($start, $end)['sales'] ?? 0);
        } catch (\Throwable $e) {
            Log::warning('New Temu One ads sales failed: '.$e->getMessage());
        }

        $summary = [
            'spend' => round($spend, 2),
            'sales' => round($sales, 2),
            'percent' => $sales > 0 ? round(($spend / $sales) * 100, 2) : 0.0,
            'window' => $window,
        ];

        try {
            Cache::put('newtemuone_channel_ads_summary', $summary, now()->addMinutes(10));
        } catch (\Throwable $e) {
            // Cache unavailable — value is still correct for this request.
        }

        return $memo = $summary;
    }

    public function dataJson()
    {
        try {
            $rows = $this->hideUnlistedTemuLivePrices($this->attachBigSale($this->attachMarketplaceLinks($this->attachMarketplaceIds(
                $this->attachEbaySprices($this->attachMarketplacePrices($this->persistSuggestedCatalog()['rows']))
            ))));

            return response()->json(array_merge($rows, $this->parentSummaryRows($rows)));
        } catch (\Exception $e) {
            Log::error('Error fetching New Temu One data: ' . $e->getMessage());

            return response()->json(['error' => 'Failed to fetch data'], 500);
        }
    }

    /**
     * Big Sale discount of each SKU (bs_discount, bs_start, bs_end, bs_active, bs_status). Rows without one are untouched.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function attachBigSale(array $rows): array
    {
        try {
            $bySku = [];
            foreach (NewTemuoneBigSaleDiscount::query()->get() as $rec) {
                $bySku[strtolower($rec->sku)] = $rec->toRowFields();
            }
        } catch (\Throwable $e) {
            // Table not migrated yet — the page works without the Big Sale columns filled.
            return $rows;
        }
        if (! $bySku) {
            return $rows;
        }
        foreach ($rows as &$row) {
            $key = strtolower(trim((string) ($row['(Child) sku'] ?? $row['sku'] ?? '')));
            if ($key !== '' && isset($bySku[$key])) {
                $row = array_merge($row, $bySku[$key]);
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Save + apply a Big Sale discount on the given SKUs for a period (inserts or replaces each SKU's discount).
     */
    public function saveBigSale(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'discount_pct' => 'required|numeric|min:0.01|max:95',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ]);

        $user = optional($request->user())->name;
        $now = now();
        $skus = array_values(array_unique(array_map('trim', $data['skus'])));
        // A new / changed discount has not been sent to Temu yet: clear the old Temu result.
        $temuReset = $this->bigSaleHasTemuCols()
            ? ['temu_status' => null, 'temu_activity_id' => null, 'temu_goods_id' => null, 'temu_message' => null, 'temu_applied_at' => null]
            : [];
        foreach ($skus as $sku) {
            NewTemuoneBigSaleDiscount::updateOrCreate(
                ['sku' => $sku],
                [
                    'discount_pct' => round((float) $data['discount_pct'], 2),
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'is_active' => true,
                    'applied_by' => $user,
                    'applied_at' => $now,
                ] + $temuReset
            );
        }

        return response()->json(['success' => true, 'saved' => count($skus), 'items' => $this->bigSaleItems($skus)]);
    }

    /** Switch the Big Sale discount of the given SKUs off (the record and its period are kept). */
    public function deactivateBigSale(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
        ]);
        $skus = array_values(array_unique(array_map('trim', $data['skus'])));
        $stopped = 0;
        foreach (array_chunk($skus, 500) as $chunk) {
            $stopped += NewTemuoneBigSaleDiscount::whereIn('sku', $chunk)->update(['is_active' => false]);
        }

        return response()->json(['success' => true, 'stopped' => $stopped, 'items' => $this->bigSaleItems($skus)]);
    }

    /** @param list<string> $skus */
    private function bigSaleItems(array $skus): array
    {
        $items = [];
        foreach (array_chunk($skus, 500) as $chunk) {
            foreach (NewTemuoneBigSaleDiscount::whereIn('sku', $chunk)->get() as $rec) {
                $items[] = ['sku' => $rec->sku] + $rec->toRowFields();
            }
        }

        return $items;
    }

    /** Temu activityType of the official Big Sale (bg.promotion.activity.query). */
    private const BIG_SALE_ACTIVITY_TYPE = 100;

    private const BIG_SALE_MAX_ENROLL = 50;

    /** The Temu-result columns exist (migration 2026_12_06_000100 ran). */
    private function bigSaleHasTemuCols(): bool
    {
        return $this->hasTable('new_temuone_big_sale_discounts')
            && Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_status');
    }

    /**
     * Remember what Temu said for each SKU, so "Big Sale Running" only shows for SKUs Temu really enrolled.
     * A SKU Temu already enrolled is never downgraded by a later "skipped" note.
     *
     * @param  list<array{sku: string, status: string, message?: string|null, goods_id?: string|null}>  $results  status: ok|failed|skipped
     */
    private function bigSaleRecordTemu(array $results, string $activityId): void
    {
        if (! $this->bigSaleHasTemuCols()) {
            return;
        }
        $map = ['ok' => NewTemuoneBigSaleDiscount::TEMU_ENROLLED, 'failed' => NewTemuoneBigSaleDiscount::TEMU_FAILED, 'skipped' => NewTemuoneBigSaleDiscount::TEMU_SKIPPED];
        foreach ($results as $r) {
            $status = $map[$r['status']] ?? null;
            if ($status === null) {
                continue;
            }
            $q = NewTemuoneBigSaleDiscount::query()->where('sku', $r['sku']);
            if ($status !== NewTemuoneBigSaleDiscount::TEMU_ENROLLED) {
                $q->where(function ($w) {
                    $w->whereNull('temu_status')->orWhere('temu_status', '!=', NewTemuoneBigSaleDiscount::TEMU_ENROLLED);
                });
            }
            $q->update([
                'temu_status' => $status,
                'temu_activity_id' => $activityId,
                'temu_goods_id' => $r['goods_id'] ?? null,
                'temu_message' => $status === NewTemuoneBigSaleDiscount::TEMU_ENROLLED ? 'Enrolled in Temu activity '.$activityId : mb_substr((string) ($r['message'] ?? ''), 0, 2000),
                'temu_applied_at' => now(),
            ]);
        }
    }

    private function bigSalePromo(): TemuPromotionApiService
    {
        return new TemuPromotionApiService(app(TemuApiService::class));
    }

    /** Temu sends seconds or milliseconds; return seconds. */
    private function bigSaleTs(mixed $v): int
    {
        $n = (int) $v;

        return $n > 100000000000 ? intdiv($n, 1000) : $n;
    }

    /**
     * Official Big Sale activities Temu 1 can still join (ongoing + not started, not ended), earliest start first.
     *
     * @return array{success: bool, message: string, activities: list<array<string, mixed>>}
     */
    private function bigSaleOpenActivities(TemuPromotionApiService $promo): array
    {
        $now = time();
        $out = [];
        foreach ([TemuPromotionApiService::STATUS_ONGOING, TemuPromotionApiService::STATUS_NOT_STARTED] as $status) {
            $res = $promo->queryActivities(self::BIG_SALE_ACTIVITY_TYPE, $status, 1, 100);
            if (! $res['success']) {
                return ['success' => false, 'message' => $res['message'], 'activities' => []];
            }
            foreach ($res['activities'] as $a) {
                $id = (string) ($a['activityId'] ?? '');
                $start = $this->bigSaleTs($a['activityStartTime'] ?? 0);
                $end = $this->bigSaleTs($a['activityEndTime'] ?? 0);
                if ($id === '' || ($end !== 0 && $end <= $now)) {
                    continue;
                }
                $out[$id] = [
                    'activity_id' => $id,
                    'name' => (string) ($a['activityName'] ?? ('Official Big Sale '.$id)),
                    'status' => $status === TemuPromotionApiService::STATUS_ONGOING ? 'Ongoing' : 'Not started',
                    'start' => $start > 0 ? date('Y-m-d H:i', $start) : null,
                    'end' => $end > 0 ? date('Y-m-d H:i', $end) : null,
                    'start_ts' => $start,
                ];
            }
        }
        $list = array_values($out);
        usort($list, static fn ($x, $y) => $x['start_ts'] <=> $y['start_ts']);

        return ['success' => true, 'message' => 'OK', 'activities' => $list];
    }

    /**
     * What Temu would enroll for the given SKUs in one Big Sale activity (Temu's candidate goods joined with our INV).
     * Sends nothing to Temu except read calls.
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message?: string, items?: list<array<string, mixed>>, plan?: array<string, array<string, mixed>>}
     */
    private function bigSaleTemuPlan(array $skus, string $activityId, bool $refresh): array
    {
        $plan = app(TemuPromotionsController::class)->buildPlan('temu', $activityId, $refresh);
        if (! $plan['success']) {
            return ['success' => false, 'message' => (string) ($plan['message'] ?? 'Could not read Temu candidate goods.')];
        }

        $want = [];
        foreach ($skus as $s) {
            $want[strtolower(trim($s))] = trim($s);
        }
        $found = [];
        $goodsRows = [];
        foreach ($plan['rows'] as $row) {
            $goodsRows[(string) $row['goods_id']] = $row;
            foreach ($row['skus'] as $s) {
                $k = strtolower(trim((string) $s['sku']));
                if ($k !== '' && isset($want[$k]) && ! isset($found[$k])) {
                    $found[$k] = ['row' => $row, 'price' => (float) $s['price']];
                }
            }
        }

        // SKUs Temu did not put on this activity's invite list: Temu gives no reason per SKU, so say that plainly
        // and show what we know about the SKU (listing status, Temu qty, our INV).
        $missing = [];
        foreach ($want as $k => $sku) {
            if (! isset($found[$k])) {
                $missing[$k] = $sku;
            }
        }
        $metricBySku = [];
        $invBySku = collect();
        if ($missing !== []) {
            try {
                foreach (TemuMetric::query()->whereIn('sku', array_values($missing))->get(['sku', 'goods_id', 'listing_status', 'quantity']) as $m) {
                    $metricBySku[strtolower(trim((string) $m->sku))] = $m;
                }
                $invBySku = ShopifySku::mapByProductSkus(array_values($missing));
            } catch (\Throwable $e) {
                // Diagnosis is a nice-to-have, never block the preview.
            }
        }
        $invited = count($goodsRows);

        $items = [];
        foreach ($want as $k => $sku) {
            if (! isset($found[$k])) {
                $m = $metricBySku[$k] ?? null;
                $why = 'Not on Temu\'s invite list for this activity ('.$invited.' of our goods are invited). Temu gives no reason per SKU.';
                if ($m === null) {
                    $why .= ' Our side: SKU not found in our Temu data (no goods id).';
                } else {
                    $inv = (int) floor((float) ($invBySku->get($sku)->inv ?? 0));
                    $why .= ' Our side: goods '.$m->goods_id.', Temu listing '.($m->listing_status ?: 'unknown').', Temu qty '.(int) $m->quantity.', INV '.$inv.'.';
                }
                $items[] = [
                    'sku' => $sku, 'goods_id' => null, 'status' => 'skip', 'activity_price' => null,
                    'rec_qty' => 0, 'inv' => 0, 'qty' => 0, 'other_skus' => [],
                    'reason' => $why,
                ];
                continue;
            }
            $row = $found[$k]['row'];
            $others = [];
            foreach ($row['skus'] as $s) {
                $n = trim((string) $s['sku']);
                if ($n !== '' && ! isset($want[strtolower($n)])) {
                    $others[] = $n;
                }
            }
            $items[] = [
                'sku' => $sku,
                'goods_id' => (string) $row['goods_id'],
                'status' => $row['status'] === 'ready' ? 'ready' : 'skip',
                'activity_price' => $found[$k]['price'],
                'rec_qty' => (int) $row['rec_qty'],
                'inv' => (int) $row['inv'],
                'qty' => (int) $row['qty'],
                'other_skus' => $others,
                'reason' => $row['reason'],
                // Temu can refuse a quantity below what it asks for. We never send more than our stock (INV).
                'warning' => ($row['status'] === 'ready' && (int) $row['qty'] < (int) $row['rec_qty'])
                    ? 'Our INV '.(int) $row['inv'].' is below the '.(int) $row['rec_qty'].' units Temu asks for in this activity - Temu may reject the enroll.'
                    : null,
            ];
        }

        return ['success' => true, 'items' => $items, 'plan' => $goodsRows];
    }

    /**
     * Step 2 of "Save & Apply" on Temu: dry run. Lists the open Official Big Sale activities and, for the chosen one,
     * which of the SKUs Temu lets us enroll with Temu's own activity price and quantity. Sends nothing to Temu.
     */
    public function bigSaleTemuPreview(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'activity_id' => 'nullable|string|max:40',
            'refresh' => 'nullable|boolean',
        ]);
        $skus = array_values(array_unique(array_map('trim', $data['skus'])));

        $promo = $this->bigSalePromo();
        $acts = $this->bigSaleOpenActivities($promo);
        if (! $acts['success']) {
            return response()->json(['success' => false, 'message' => 'Temu: '.$acts['message']], 502);
        }
        if ($acts['activities'] === []) {
            return response()->json([
                'success' => true, 'activities' => [], 'activity_id' => null, 'items' => [],
                'message' => 'Temu has no open Official Big Sale to join right now. Nothing was applied on Temu.',
            ]);
        }

        $ids = array_column($acts['activities'], 'activity_id');
        $activityId = (string) ($data['activity_id'] ?? '');
        if ($activityId === '' || ! in_array($activityId, $ids, true)) {
            $activityId = $ids[0];
        }

        $plan = $this->bigSaleTemuPlan($skus, $activityId, (bool) ($data['refresh'] ?? false));
        if (! $plan['success']) {
            return response()->json(['success' => false, 'message' => 'Temu: '.$plan['message']], 502);
        }

        $ready = count(array_filter($plan['items'], static fn ($i) => $i['status'] === 'ready'));

        // Remember why Temu will not take a SKU (nothing is sent), so the grid does not say "Running" for it.
        $skipped = [];
        foreach ($plan['items'] as $it) {
            if ($it['status'] !== 'ready') {
                $skipped[] = ['sku' => $it['sku'], 'goods_id' => $it['goods_id'], 'status' => 'skipped', 'message' => $it['reason']];
            }
        }
        $this->bigSaleRecordTemu($skipped, $activityId);

        return response()->json([
            'success' => true,
            'activities' => $acts['activities'],
            'activity_id' => $activityId,
            'ready' => $ready,
            'skipped' => count($plan['items']) - $ready,
            'items' => $plan['items'],
            'rows' => $this->bigSaleItems($skus),
        ]);
    }

    /**
     * Step 3 of "Save & Apply" on Temu: enroll the ready goods in the chosen Official Big Sale.
     * Needs confirm=1. Only goods that are "ready" in the plan are sent, never forced. A goods is enrolled once with all of
     * its SKUs at Temu's activity price (Temu refuses partial SKU sets).
     */
    public function bigSaleTemuEnroll(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'activity_id' => 'required|string|regex:/^\d+$/|max:40',
            'confirm' => 'required|accepted',
        ]);
        $skus = array_values(array_unique(array_map('trim', $data['skus'])));
        $activityId = (string) $data['activity_id'];

        $promo = $this->bigSalePromo();
        $acts = $this->bigSaleOpenActivities($promo);
        if (! $acts['success']) {
            return response()->json(['success' => false, 'message' => 'Temu: '.$acts['message']], 502);
        }
        if (! in_array($activityId, array_column($acts['activities'], 'activity_id'), true)) {
            return response()->json(['success' => false, 'message' => 'That activity is not an open Official Big Sale on Temu.'], 422);
        }

        $plan = $this->bigSaleTemuPlan($skus, $activityId, false);
        if (! $plan['success']) {
            return response()->json(['success' => false, 'message' => 'Temu: '.$plan['message']], 502);
        }

        $goodsToSkus = [];
        $results = [];
        foreach ($plan['items'] as $it) {
            if ($it['status'] !== 'ready') {
                $results[] = ['sku' => $it['sku'], 'goods_id' => $it['goods_id'], 'status' => 'skipped', 'message' => $it['reason']];
                continue;
            }
            $goodsToSkus[$it['goods_id']][] = $it['sku'];
        }
        if (count($goodsToSkus) > self::BIG_SALE_MAX_ENROLL) {
            return response()->json(['success' => false, 'message' => 'Enroll at most '.self::BIG_SALE_MAX_ENROLL.' goods per request ('.count($goodsToSkus).' selected).'], 422);
        }

        $ok = 0;
        $fail = 0;
        foreach ($goodsToSkus as $goodsId => $names) {
            $row = $plan['plan'][$goodsId];
            $skuPrices = [];
            foreach ($row['skus'] as $s) {
                $skuPrices[(string) $s['sku_id']] = (float) $s['price'];
            }
            $res = $promo->enrollGoods(
                $activityId,
                $goodsId,
                $skuPrices,
                (int) $row['qty'],
                'nto'.substr(md5($goodsId.$activityId.json_encode($skuPrices).$row['qty']), 0, 24)
            );
            Log::info('New Temu One Big Sale enroll', [
                'activity_id' => $activityId, 'goods_id' => $goodsId, 'skus' => $names, 'qty' => $row['qty'],
                'prices' => $skuPrices, 'success' => $res['success'], 'message' => $res['message'],
                'user' => optional($request->user())->email,
            ]);
            foreach ($names as $name) {
                $results[] = [
                    'sku' => $name, 'goods_id' => (string) $goodsId,
                    'status' => $res['success'] ? 'ok' : 'failed', 'message' => $res['message'],
                ];
            }
            $res['success'] ? $ok++ : $fail++;
        }

        $this->bigSaleRecordTemu($results, $activityId);

        return response()->json([
            'success' => $ok > 0 || $fail === 0,
            'activity_id' => $activityId,
            'enrolled_goods' => $ok,
            'failed_goods' => $fail,
            'results' => $results,
            'rows' => $this->bigSaleItems($skus),
            'message' => "Temu Big Sale: {$ok} goods enrolled".($fail ? ", {$fail} failed" : '').' (activity '.$activityId.').',
        ]);
    }

    /**
     * Suggested price (SPRICE) of each SKU on eBay 1 / 2 / 3, as saved by their own pages: ebay1_sprice, ebay2_sprice,
     * ebay3_sprice (0 when none). Used by the Price Alerts modal to match Temu's S PRC to the eBay S PRC.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function attachEbaySprices(array $rows): array
    {
        $skus = [];
        foreach ($rows as $r) {
            $s = trim((string) ($r['sku'] ?? ''));
            if ($s !== '') {
                $skus[$s] = true;
            }
        }
        $skus = array_keys($skus);
        $models = [
            'ebay1_sprice' => \App\Models\EbayDataView::class,
            'ebay2_sprice' => \App\Models\EbayTwoDataView::class,
            'ebay3_sprice' => \App\Models\EbayThreeDataView::class,
        ];
        $maps = [];
        foreach ($models as $field => $model) {
            $maps[$field] = [];
            try {
                if (! $this->hasTable((new $model)->getTable())) {
                    continue;
                }
                foreach (array_chunk($skus, 500) as $chunk) {
                    foreach ($model::query()->whereIn('sku', $chunk)->get(['sku', 'value']) as $item) {
                        $val = is_array($item->value) ? $item->value : (json_decode((string) $item->value, true) ?: []);
                        $sp = $val['SPRICE'] ?? $val['sprice'] ?? null;
                        $sp = ($sp !== null && $sp !== '' && (float) $sp > 0) ? round((float) $sp, 2) : 0.0;
                        $key = strtoupper(trim((string) $item->sku));
                        if ($key !== '' && $sp > 0 && ! isset($maps[$field][$key])) {
                            $maps[$field][$key] = $sp;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One eBay SPRICE lookup failed ('.$field.'): '.$e->getMessage());
            }
        }
        foreach ($rows as &$r) {
            $key = strtoupper(trim((string) ($r['sku'] ?? '')));
            foreach (array_keys($models) as $field) {
                $r[$field] = $maps[$field][$key] ?? 0;
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Listing / product id of each SKU on the other marketplaces: amz_pid (ASIN), ebay1/2/3_pid (item id),
     * tiktok1/2_pid (product id), temu2/3_pid (goods id), shein_pid (SPU, else SKU code).
     * When the marketplace holds an id on the PARENT row ("PARENT <parent>"), that id is used on every SKU
     * of the parent; otherwise the SKU's own id. Empty string when there is none. Page-only.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function attachMarketplaceIds(array $rows): array
    {
        $key = static fn ($sku) => preg_replace('/\s+/u', '', strtoupper(str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim((string) $sku))));

        // sku => id for one table. First non-empty id per SKU wins.
        $load = function (string $table, string $model, string $idCol, ?string $fallbackCol = null) use ($key): array {
            $map = [];
            if (! $this->hasTable($table)) {
                return $map;
            }
            try {
                $cols = array_values(array_filter(['sku', $idCol, $fallbackCol]));
                foreach ($model::query()->whereNotNull('sku')->get($cols) as $item) {
                    $k = $key($item->sku);
                    $id = trim((string) ($item->{$idCol} ?? ''));
                    if ($id === '' && $fallbackCol) {
                        $id = trim((string) ($item->{$fallbackCol} ?? ''));
                    }
                    if ($k !== '' && $id !== '' && ! isset($map[$k])) {
                        $map[$k] = $id;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One id lookup failed ('.$table.'): '.$e->getMessage());
            }

            return $map;
        };

        // Temu 2 / 3: goods id on the API metrics, else on the uploaded price sheet.
        $temuIds = function (string $table, string $model, string $sheetTable, string $sheetModel) use ($load): array {
            $map = $load($table, $model, 'goods_id');
            foreach ($load($sheetTable, $sheetModel, 'goods_id') as $k => $id) {
                $map[$k] ??= $id;
            }

            return $map;
        };

        $maps = [
            'amz_pid' => $load('amazon_datsheets', AmazonDatasheet::class, 'asin'),
            'ebay1_pid' => $load('ebay_metrics', EbayMetric::class, 'item_id'),
            'ebay2_pid' => $load('ebay_2_metrics', Ebay2Metric::class, 'item_id'),
            'ebay3_pid' => $load('ebay_3_metrics', Ebay3Metric::class, 'item_id'),
            'tiktok1_pid' => $load('tiktok_products', TikTokProduct::class, 'product_id'),
            'tiktok2_pid' => $load('tiktok_products_two', TikTokProductTwo::class, 'product_id'),
            'temu2_pid' => $temuIds('temu2_metrics', Temu2Metric::class, 'temu2_pricing', Temu2Pricing::class),
            'temu3_pid' => $temuIds('temu3_metrics', Temu3Metric::class, 'temu3_pricing', Temu3Pricing::class),
            'shein_pid' => $load('shein_metrics', \App\Models\SheinMetric::class, 'spu_name', 'shein_sku_code'),
        ];

        foreach ($rows as &$r) {
            $parent = preg_replace('/^PARENT\s+/i', '', trim((string) ($r['Parent'] ?? $r['parent'] ?? '')));
            $parentKey = $parent !== '' ? $key('PARENT '.$parent) : '';
            $skuKey = $key($r['sku'] ?? '');
            foreach ($maps as $field => $map) {
                $parentId = $parentKey !== '' ? ($map[$parentKey] ?? null) : null;
                $r[$field] = (string) ($parentId ?? ($map[$skuKey] ?? ''));
                // 'parent' when the id above is the parent row's id (attachMarketplaceLinks follows the same rule).
                $r[$field.'_src'] = $parentId !== null ? 'parent' : 'sku';
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Link to the SKU's listing on Amazon / eBay 1-3 / TikTok 1-2: amz_link, ebay1/2/3_link, tiktok1/2_link.
     * Parent first: the PARENT row's saved link, else a link built from the parent's id; then the SKU's own saved link,
     * else a link built from its id (Amazon /dp/ASIN, eBay /itm/ID; TikTok has no buildable link). Saved links are
     * the buyer_link (else seller_link) of the marketplace's listing-status table. Must run after attachMarketplaceIds().
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function attachMarketplaceLinks(array $rows): array
    {
        $key = static fn ($sku) => preg_replace('/\s+/u', '', strtoupper(str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim((string) $sku))));
        $isUrl = static fn ($v) => is_string($v) && preg_match('#^https?://#i', $v) === 1;

        $loadLinks = function (string $table, string $model) use ($key, $isUrl): array {
            $map = [];
            if (! $this->hasTable($table)) {
                return $map;
            }
            try {
                foreach ($model::query()->whereNotNull('sku')->get(['sku', 'value']) as $item) {
                    $val = is_array($item->value) ? $item->value : (json_decode((string) $item->value, true) ?: []);
                    $link = trim((string) ($val['buyer_link'] ?? ''));
                    if (! $isUrl($link)) {
                        $link = trim((string) ($val['seller_link'] ?? ''));
                    }
                    $k = $key($item->sku);
                    if ($k !== '' && $isUrl($link) && ! isset($map[$k])) {
                        $map[$k] = $link;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One link lookup failed ('.$table.'): '.$e->getMessage());
            }

            return $map;
        };

        $sites = [
            'amz' => [$loadLinks('amazon_listing_statuses', \App\Models\AmazonListingStatus::class), 'https://www.amazon.com/dp/'],
            'ebay1' => [$loadLinks((new \App\Models\EbayListingStatus)->getTable(), \App\Models\EbayListingStatus::class), 'https://www.ebay.com/itm/'],
            'ebay2' => [$loadLinks((new \App\Models\EbayTwoListingStatus)->getTable(), \App\Models\EbayTwoListingStatus::class), 'https://www.ebay.com/itm/'],
            'ebay3' => [$loadLinks((new \App\Models\EbayThreeListingStatus)->getTable(), \App\Models\EbayThreeListingStatus::class), 'https://www.ebay.com/itm/'],
            'tiktok1' => [$loadLinks('tiktok_shop_listing_statuses', \App\Models\TiktokShopListingStatus::class), null],
            'tiktok2' => [$loadLinks('tiktok_two_shop_listing_statuses', \App\Models\TiktokTwoShopListingStatus::class), null],
        ];

        foreach ($rows as &$r) {
            $parent = preg_replace('/^PARENT\s+/i', '', trim((string) ($r['Parent'] ?? $r['parent'] ?? '')));
            $parentKey = $parent !== '' ? $key('PARENT '.$parent) : '';
            $skuKey = $key($r['sku'] ?? '');
            foreach ($sites as $site => [$map, $urlBase]) {
                $pid = trim((string) ($r[$site.'_pid'] ?? ''));
                $built = ($urlBase !== null && $pid !== '') ? $urlBase.rawurlencode($pid) : '';
                $fromParent = ($r[$site.'_pid_src'] ?? '') === 'parent';
                $r[$site.'_link'] = (string) (
                    ($parentKey !== '' ? ($map[$parentKey] ?? null) : null)
                    ?: ($fromParent && $built !== '' ? $built : null)
                    ?: ($map[$skuKey] ?? null)
                    ?: $built
                );
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Live price of the same SKU on the other marketplaces, as each marketplace's own page shows it:
     * amz_prc (amazon_datsheets), ebay1/2/3_prc (ebay_metrics / ebay_2_metrics / ebay_3_metrics), shein_prc (shein_pricing_prices),
     * tiktok1/2_prc (tiktok_products / tiktok_products_two), temu2_prc (/new-temu2 Price) and
     * temu3_prc (/temu3-decrease Price). 0 when the SKU has no price there. Page-only: pushes never see these.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function attachMarketplacePrices(array $rows): array
    {
        $normalizeSku = static fn ($sku) => TemuShopifySalesService::normalizeTemuSku((string) $sku);
        $plainSku = static function ($sku) {
            $sku = strtoupper(trim((string) $sku));
            $sku = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $sku);

            return preg_replace('/\s+/', ' ', $sku);
        };
        $skus = [];
        foreach ($rows as $r) {
            $s = trim((string) ($r['sku'] ?? ''));
            if ($s !== '') {
                $skus[$s] = true;
            }
        }
        $skus = array_keys($skus);

        // eBay 3 — ebay_3_metrics.ebay_price (eBay 1 / 2 already come with the row).
        $ebay3 = [];
        if ($this->hasTable('ebay_3_metrics')) {
            try {
                foreach (array_chunk($skus, 500) as $chunk) {
                    $ebay3 += $this->buildPriceLookup(
                        Ebay3Metric::whereIn('sku', $chunk)->get(['sku', 'ebay_price']),
                        $plainSku,
                        static fn ($row) => is_numeric($row->ebay_price ?? null) ? (float) $row->ebay_price : null
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One eBay 3 price lookup failed: '.$e->getMessage());
            }
        }

        // Shein — shein_pricing_prices.special_offer_price (the price /shein-pricing uses for every calculation).
        $sheinKey = static function ($sku) {
            $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim((string) $sku));
            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

            return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku));
        };
        $shein = [];
        if ($this->hasTable('shein_pricing_prices')) {
            try {
                foreach (\App\Models\SheinPricingPrice::query()->get(['sku', 'special_offer_price']) as $item) {
                    $key = $sheinKey($item->sku);
                    $price = round((float) ($item->special_offer_price ?? 0), 2);
                    if ($key !== '' && $price > 0 && ! isset($shein[$key])) {
                        $shein[$key] = $price;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One Shein price lookup failed: '.$e->getMessage());
            }
        }

        // TikTok 1 / 2 — one price per SKU, live listing first. Seller SKUs can hold NBSP, so match on the normalized key.
        $tiktokKey = static fn ($sku) => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $sku)));
        $tiktokPrices = function (string $table, string $model) use ($tiktokKey): array {
            $out = [];
            if (! $this->hasTable($table)) {
                return $out;
            }
            try {
                $live = [];
                foreach ($model::query()->get(['sku', 'price', 'listing_status']) as $item) {
                    $key = $tiktokKey($item->sku);
                    $price = round((float) ($item->price ?? 0), 2);
                    if ($key === '' || ! ($price > 0)) {
                        continue;
                    }
                    $isLive = TikTokShopService::isLiveListingStatus($item->listing_status ?? '');
                    if (! isset($out[$key]) || ($isLive && empty($live[$key]))) {
                        $out[$key] = $price;
                        $live[$key] = $isLive;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One TikTok price lookup failed ('.$table.'): '.$e->getMessage());
            }

            return $out;
        };
        $tiktok1 = $tiktokPrices('tiktok_products', TikTokProduct::class);
        $tiktok2 = $tiktokPrices('tiktok_products_two', TikTokProductTwo::class);

        // Temu 2 — /new-temu2: price sheet base wins over the API base. Temu 3 — /temu3-decrease: API base wins, sheet fills gaps.
        $baseBySku = static function (string $metricTable, string $metricModel, string $sheetTable, string $sheetModel, bool $sheetWins) use ($normalizeSku): array {
            $bases = [];
            try {
                if (Schema::hasTable($metricTable)) {
                    foreach ($metricModel::query()->get(['sku', 'base_price']) as $m) {
                        $k = $normalizeSku($m->sku);
                        $b = (float) ($m->base_price ?? 0);
                        if ($k !== '' && (! isset($bases[$k]) || ($b > 0 && $bases[$k] <= 0))) {
                            $bases[$k] = $b;
                        }
                    }
                }
                if (Schema::hasTable($sheetTable)) {
                    $seen = [];
                    foreach ($sheetModel::query()->get(['sku', 'base_price']) as $s) {
                        $k = $normalizeSku($s->sku);
                        $b = ($s->base_price !== null && $s->base_price !== '') ? (float) $s->base_price : 0.0;
                        if ($k === '' || isset($seen[$k]) || ! ($b > 0)) {
                            continue;
                        }
                        $seen[$k] = true;
                        if ($sheetWins || ! (($bases[$k] ?? 0) > 0)) {
                            $bases[$k] = $b;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('New Temu One '.$metricTable.' price lookup failed: '.$e->getMessage());
            }

            return $bases;
        };
        $temu2Bases = $this->hasTable('temu2_metrics') || $this->hasTable('temu2_pricing')
            ? $baseBySku('temu2_metrics', Temu2Metric::class, 'temu2_pricing', Temu2Pricing::class, true) : [];
        $temu3Bases = $this->hasTable('temu3_metrics') || $this->hasTable('temu3_pricing')
            ? $baseBySku('temu3_metrics', Temu3Metric::class, 'temu3_pricing', Temu3Pricing::class, false) : [];

        foreach ($rows as &$r) {
            $sku = trim((string) ($r['sku'] ?? ''));
            $r['amz_prc'] = (float) ($r['a_price'] ?? 0);
            $r['ebay1_prc'] = (float) ($r['e_price'] ?? 0);
            $r['ebay2_prc'] = (float) ($r['e2_price'] ?? 0);
            $r['ebay3_prc'] = $this->lookupMappedPrice($ebay3, $sku, $plainSku);
            $r['shein_prc'] = (float) ($shein[$sheinKey($sku)] ?? 0);
            $r['tiktok1_prc'] = (float) ($tiktok1[$tiktokKey($sku)] ?? 0);
            $r['tiktok2_prc'] = (float) ($tiktok2[$tiktokKey($sku)] ?? 0);
            $nk = $normalizeSku($sku);
            $b2 = (float) ($temu2Bases[$nk] ?? 0);
            $b3 = (float) ($temu3Bases[$nk] ?? 0);
            // Same as /new-temu2 Price (it now uses the /new-temuone formula).
            $r['temu2_prc'] = $b2 > 0 ? TemuShopifySalesService::newTemuonePriceFromBase($b2) : 0.0;
            $r['temu3_prc'] = $b3 > 0 ? TemuShopifySalesService::newTemuonePriceFromBase($b3) : 0.0;
        }
        unset($r);

        return $rows;
    }

    /**
     * One summary row per Parent (INV / L30 / Temu L30..L60 / Views summed over its SKUs) for the
     * View: All | Parent | SKU filter. Page-only: not part of persistSuggestedCatalog, so pushes never see them.
     * Views are Goods ID level (variants share one listing), so each Goods ID counts once.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function parentSummaryRows(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $parent = trim((string) ($r['Parent'] ?? ''));
            if ($parent === '') {
                continue;
            }
            $groups[$parent][] = $r;
        }

        $out = [];
        foreach ($groups as $parent => $kids) {
            $inv = 0.0;
            $l30 = 0.0;
            $t30 = 0;
            $t45 = 0;
            $t60 = 0;
            $t7 = 0;
            $viewsByGoods = [];
            $viewsNoGoods = 0;
            foreach ($kids as $k) {
                $inv += (float) ($k['INV'] ?? 0);
                $l30 += (float) ($k['L30'] ?? 0);
                $t30 += (int) ($k['temu_l30'] ?? 0);
                $t45 += (int) ($k['temu_l45'] ?? 0);
                $t60 += (int) ($k['temu_l60'] ?? 0);
                $t7 += (int) ($k['temu_l7'] ?? 0);
                $v = (int) ($k['views'] ?? 0);
                $gid = trim((string) ($k['temu_goods_id'] ?? ''));
                if ($gid === '') {
                    $viewsNoGoods += $v;
                } elseif (! isset($viewsByGoods[$gid]) || $v > $viewsByGoods[$gid]) {
                    $viewsByGoods[$gid] = $v;
                }
            }
            $views = $viewsNoGoods + array_sum($viewsByGoods);
            $label = 'PARENT '.$parent;
            $out[] = [
                'is_parent_summary' => true,
                'Parent' => $parent,
                'parent' => $parent,
                'sku' => $label,
                '(Child) sku' => $label,
                'INV' => (int) round($inv),
                'inventory' => (int) round($inv),
                'L30' => (int) round($l30),
                'temu_l30' => $t30,
                'temu_l45' => $t45,
                'temu_l60' => $t60,
                'temu_l7' => $t7,
                'views' => $views,
                'cvr_percent' => $views > 0 ? round(($t30 / $views) * 100, 2) : 0.0,
                'cvr_30' => $views > 0 ? round(($t30 / $views) * 100, 2) : 0.0,
                'cvr_45' => $views > 0 ? round(($t45 / $views) * 100, 2) : 0.0,
                'cvr_60' => $views > 0 ? round(($t60 / $views) * 100, 2) : 0.0,
                'Dil%' => $inv > 0 ? round(($l30 / $inv) * 100, 2) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * Live B Price / Price belong on a finished Temu 1 listing. Incomplete, Draft,
     * and Deleted goods can still hold a supplier price, and a blank goods_id is
     * not Listed. Push jobs keep persistSuggestedCatalog() prices unchanged.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function hideUnlistedTemuLivePrices(array $rows): array
    {
        $metricsBySku = [];
        try {
            foreach (TemuMetric::query()->get(['sku', 'goods_id', 'listing_status']) as $metric) {
                $key = strtoupper(trim((string) $metric->sku));
                if ($key === '' || isset($metricsBySku[$key])) {
                    continue;
                }
                $metricsBySku[$key] = $metric;
            }
        } catch (\Throwable $e) {
            Log::warning('New Temu One listed-price lookup failed: '.$e->getMessage());
        }

        foreach ($rows as $i => $row) {
            if (! empty($row['is_parent_summary'])) {
                continue;
            }
            $sku = trim((string) ($row['(Child) sku'] ?? $row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $metric = $metricsBySku[strtoupper($sku)] ?? null;
            $goodsId = $row['temu_goods_id'] ?? ($metric->goods_id ?? null);
            $listingStatus = $metric->listing_status ?? null;
            if (TemuOneListedPrice::showsLivePrice($sku, $goodsId, is_string($listingStatus) ? $listingStatus : null)) {
                continue;
            }
            $rows[$i] = TemuOneListedPrice::clearLivePrice($row);
        }

        return $rows;
    }

    /**
     * Hydrate /new-temuone rows and persist NTO_SPRICE (Dil + LMP cap).
     * Shared by the page and newtemuone:sprc-dil-auto-push so Dil $ lands
     * in temu_data_view even when the tab is closed.
     *
     * @return array{rows: list<array<string, mixed>>, stats: array{candidates: int, applied: int, reused: int}}
     */
    public function persistSuggestedCatalog(?int $limit = null, bool $dryRun = false): array
    {
            $productMasters = ProductMaster::orderBy('parent', 'asc')
                ->orderBy('sku', 'asc')
                ->get();

            $productMasters = $productMasters->filter(function ($item) {
                return stripos((string) $item->sku, 'PARENT') === false;
            })->values();

            if ($limit !== null && $limit > 0) {
                $productMasters = $productMasters->take($limit)->values();
            }

            $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();
            $shopifyData = ShopifySku::mapByProductSkus($skus);

            try {
                $this->lmpSkuGroupService->prepareForSkus($skus);
            } catch (\Throwable $e) {
                Log::warning('New Temu One LmpSkuGroupService prepareForSkus failed: '.$e->getMessage());
            }

            $listingStatusData = TemuListingStatus::whereIn('sku', $skus)
                ->get()
                ->mapWithKeys(function ($item) {
                    return [strtolower((string) $item->sku) => $item];
                });

            $normalizeSku = static function ($sku) {
                $sku = strtoupper(trim((string) $sku));
                $sku = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $sku);
                $sku = preg_replace('/\s+/', ' ', $sku);

                return $sku;
            };

            $temuMetricsBySku = [];
            foreach (TemuMetric::query()->get(['sku', 'base_price', 'recommended_base_price', 'goods_id', 'sku_id', 'product_clicks_l30', 'quantity']) as $metric) {
                $key = $normalizeSku($metric->sku);
                if ($key === '') {
                    continue;
                }
                $price = (float) ($metric->base_price ?? 0);
                $existing = $temuMetricsBySku[$key] ?? null;
                if (!$existing || ($price > 0 && (float) ($existing->base_price ?? 0) <= 0)) {
                    // Keep a recommended supply price from the row this one replaces.
                    if ($existing && !((float) ($metric->recommended_base_price ?? 0) > 0) && (float) ($existing->recommended_base_price ?? 0) > 0) {
                        $metric->recommended_base_price = $existing->recommended_base_price;
                    }
                    $temuMetricsBySku[$key] = $metric;
                } elseif (!((float) ($existing->recommended_base_price ?? 0) > 0) && (float) ($metric->recommended_base_price ?? 0) > 0) {
                    $existing->recommended_base_price = $metric->recommended_base_price;
                }
            }

            // Views — same as /temu1-data: temu_view_data.product_clicks by goods_id,
            // else temu_metrics.product_clicks_l30 + Ads API clicks when the sheet has no row.
            $viewDataByGoodsId = $this->hasTable('temu_view_data')
                ? TemuViewData::selectRaw('goods_id, SUM(product_clicks) as product_clicks')
                    ->groupBy('goods_id')
                    ->get()
                    ->keyBy(fn ($r) => TemuGoodsIdHelper::normalizeKey($r->goods_id))
                : collect();

            $adsViewsByGoodsId = collect();
            if ($this->hasTable('temu_ads_api_reports')) {
                $adsViewsByGoodsId = TemuAdsApiReport::query()
                    ->liveAds()
                    ->inLatestWindow('L30')
                    ->whereNotNull('goods_id')
                    ->get(['goods_id', 'clicks'])
                    ->filter(fn ($r) => TemuGoodsIdHelper::normalizeKey($r->goods_id))
                    ->keyBy(fn ($r) => TemuGoodsIdHelper::normalizeKey($r->goods_id))
                    ->map(fn ($r) => (int) ($r->clicks ?? 0));
            }

            // L30 qty from temu_orders — same source/window as /temu-tabulator (Qty Purchased).
            $l30ByNormalizedSku = [];
            $noSpaceToNormalized = [];
            foreach ($skus as $sku) {
                $n = $normalizeSku($sku);
                if ($n === '') {
                    continue;
                }
                $l30ByNormalizedSku[$n] = 0;
                $noSpace = str_replace(' ', '', $n);
                if ($noSpace !== '') {
                    $noSpaceToNormalized[$noSpace] = $n;
                }
            }

            $l60ByNormalizedSku = $l30ByNormalizedSku;
            $l7ByNormalizedSku = $l30ByNormalizedSku;

            $tallyOrders = function (array $window, array &$bucket) use ($normalizeSku, $noSpaceToNormalized): void {
                foreach ($this->temuOrderQtyBySku($window[0], $window[1]) as $raw => $qty) {
                    $n = $normalizeSku($raw);
                    if (isset($bucket[$n])) {
                        $bucket[$n] += $qty;
                    } else {
                        $nNoSpace = str_replace(' ', '', $n);
                        if (isset($noSpaceToNormalized[$nNoSpace])) {
                            $bucket[$noSpaceToNormalized[$nNoSpace]] += $qty;
                        }
                    }
                }
            };

            $tallyOrders(TemuShopifySalesService::channelMasterL30Window(), $l30ByNormalizedSku);
            // Prior 30 complete Pacific days (31–60). Feeds CVR 45 / CVR 60, which is what
            // the CVR up/down arrow and the Sprc Dil CVR overlay compare against.
            $tallyOrders(TemuShopifySalesService::channelMasterL60Window(), $l60ByNormalizedSku);
            // L7: 7 complete Pacific days ending yesterday. Feeds the Temu L7 / PTL30 columns.
            $tallyOrders(TemuShopifySalesService::channelMasterL7Window(), $l7ByNormalizedSku);

            $lookupStdPrc = $this->buildStdPriceLookup($skus, $normalizeSku);
            $amazonPriceBySku = [];
            $ebayPriceBySku = [];
            $ebay2PriceBySku = [];
            foreach (array_chunk($skus, 500) as $skuChunk) {
                $amazonPriceBySku += $this->buildPriceLookup(
                    AmazonDatasheet::whereIn('sku', $skuChunk)->get(['sku', 'price']),
                    $normalizeSku,
                    static fn ($row) => is_numeric($row->price ?? null) ? (float) $row->price : null
                );
                $ebayPriceBySku += $this->buildPriceLookup(
                    EbayMetric::whereIn('sku', $skuChunk)->get(['sku', 'ebay_price']),
                    $normalizeSku,
                    static fn ($row) => is_numeric($row->ebay_price ?? null) ? (float) $row->ebay_price : null
                );
                $ebay2PriceBySku += $this->buildPriceLookup(
                    Ebay2Metric::whereIn('sku', $skuChunk)->get(['sku', 'ebay_price']),
                    $normalizeSku,
                    static fn ($row) => is_numeric($row->ebay_price ?? null) ? (float) $row->ebay_price : null
                );
            }

            $dilStore = DilRuleSpriceApplyService::for('temu')->loadDilGroiStore();
            $dilRules = $dilStore['rules'] ?? [];
            $cvrAdj = $dilStore['cvr_adj'] ?? null;
            // Ageing Rule (Sprc Dil modal): the SKU's age band adds points to the Target NROI. Age lookups only when a band has points.
            $ageAdj = is_array($dilStore['age_adj'] ?? null) ? $dilStore['age_adj'] : null;
            $ageAdjActive = false;
            foreach ((array) $ageAdj as $ageBand) {
                if (is_array($ageBand) && is_numeric($ageBand['points'] ?? null) && abs((float) $ageBand['points']) > 0.00001) {
                    $ageAdjActive = true;
                    break;
                }
            }
            $ageCtl = null;
            $agePushBySku = [];
            $ageLastSaleBySku = [];
            if ($ageAdjActive) {
                try {
                    $ageCtl = app(\App\Http\Controllers\ProductMaster\InvDaysController::class);
                    $ageSources = $ageCtl->ageDaySources();
                    $agePushBySku = $ageSources['push'] ?? [];
                    $ageLastSaleBySku = $ageSources['last_sale'] ?? [];
                } catch (\Throwable $e) {
                    Log::warning('New Temu One age days lookup failed: '.$e->getMessage());
                    $ageCtl = null;
                }
            }
            $suggestedStore = new NewTemuoneSuggestedPriceStore();
            $suggestedStore->loadForSkus($skus);
            $percentage = TemuShopifySalesService::temuMarginDecimal();
            // Channel Ads% (the header badge, same as /channel-master): SNPFT = SGPRFT − Ads%, SNROI nets S PRC × Ads% off S Profit.
            $adsPercent = (float) ($this->temuChannelAdsSummary()['percent'] ?? 0);

            $temuLmpByNormalizedSku = [];
            if ($this->hasTable('temu_lmp')) {
                foreach (TemuLmp::all() as $row) {
                    $nk = $normalizeSku($row->sku);
                    if ($nk !== '' && !isset($temuLmpByNormalizedSku[$nk])) {
                        $temuLmpByNormalizedSku[$nk] = $row;
                    }
                }
            }

            $result = [];

            foreach ($productMasters as $pm) {
                $sku = (string) $pm->sku;
                $shopify = $shopifyData->get($pm->sku);
                $listingStatus = $listingStatusData[strtolower($sku)] ?? null;
                $temuMetric = $temuMetricsBySku[$normalizeSku($sku)] ?? null;

                $inv = (float) ($shopify->inv ?? 0);
                $ovL30 = (float) ($shopify->quantity ?? 0);
                $temuL30 = (int) ($l30ByNormalizedSku[$normalizeSku($sku)] ?? 0);
                $goodsIdKey = $temuMetric
                    ? TemuGoodsIdHelper::normalizeKey($temuMetric->goods_id ?? null)
                    : null;
                $viewDataItem = $goodsIdKey ? $viewDataByGoodsId->get($goodsIdKey) : null;
                $oClicks = $viewDataItem ? (int) $viewDataItem->product_clicks : 0;
                $productClicks = $viewDataItem
                    ? $oClicks
                    : (int) ($temuMetric?->product_clicks_l30 ?? 0);
                $adsViews = $goodsIdKey ? (int) ($adsViewsByGoodsId->get($goodsIdKey) ?? 0) : 0;
                $views = $oClicks > 0 ? $oClicks : ($productClicks + $adsViews);
                $cvrPercent = $views > 0 ? round(($temuL30 / $views) * 100, 2) : 0.0;
                // Same CVR 45 / CVR 60 definition as /temu2-decrease: one Views denominator,
                // L45 units being the midpoint of the current and prior 30-day windows.
                $temuL60 = (int) ($l60ByNormalizedSku[$normalizeSku($sku)] ?? 0);
                $temuL45 = round(($temuL30 + $temuL60) / 2, 2);
                $temuL7 = (int) ($l7ByNormalizedSku[$normalizeSku($sku)] ?? 0);
                $cvr45 = $views > 0 ? round(($temuL45 / $views) * 100, 2) : 0.0;
                $cvr60 = $views > 0 ? round(($temuL60 / $views) * 100, 2) : 0.0;

                $buyerLink = '';
                $sellerLink = '';
                if ($listingStatus) {
                    $statusValue = is_array($listingStatus->value)
                        ? $listingStatus->value
                        : (json_decode((string) $listingStatus->value, true) ?? []);
                    if (!empty($statusValue['buyer_link'])) {
                        $buyerLink = $statusValue['buyer_link'];
                    }
                    if (!empty($statusValue['seller_link'])) {
                        $sellerLink = $statusValue['seller_link'];
                    }
                }

                $dilPct = $inv == 0.0 ? 0.0 : round(($ovL30 / $inv) * 100, 2);
                $values = is_array($pm->Values)
                    ? $pm->Values
                    : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
                $lp = $this->productMasterLp($values, $pm);
                $temuShip = ProductMasterTemuShip::forPricing($values, $pm);
                $basePrice = $temuMetric ? (float) ($temuMetric->base_price ?? 0) : 0.0;
                $rPrice = TemuShopifySalesService::computeRPrice($basePrice);
                // Price = the S PRC that pushes this base (inverse of S Base Prc), so equal bases show equal S PRC and Price.
                $tPrice = TemuShopifySalesService::newTemuonePriceFromBase($basePrice);
                // Rec Price sits next to Price: Temu's recommended supply price, same formula as Price.
                $recommendedBase = $temuMetric ? (float) ($temuMetric->recommended_base_price ?? 0) : 0.0;
                $recommendedPrice = $recommendedBase > 0
                    ? TemuShopifySalesService::newTemuonePriceFromBase($recommendedBase)
                    : 0.0;
                $amazonPrice = $this->lookupMappedPrice($amazonPriceBySku, $sku, $normalizeSku);
                $ebayPrice = $this->lookupMappedPrice($ebayPriceBySku, $sku, $normalizeSku);
                $ebay2Price = $this->lookupMappedPrice($ebay2PriceBySku, $sku, $normalizeSku);
                $stdPrc = $lookupStdPrc($sku);
                if ($stdPrc === null) {
                    foreach ($this->lmpSkuGroupService->groupContaining($sku) as $linkedSku) {
                        $stdPrc = $lookupStdPrc($linkedSku);
                        if ($stdPrc !== null) {
                            break;
                        }
                    }
                }

                $lmpInfo = $this->resolveTemu2Lmp($sku, $temuLmpByNormalizedSku, $normalizeSku);
                $agePoints = 0.0;
                if ($ageCtl !== null && $inv > 0) {
                    $ageDaysForSku = $ageCtl->ageDays($sku, $inv, $agePushBySku, $ageLastSaleBySku);
                    $agePoints = \App\Support\AmazonDilGroiRule::ageAdjPoints($ageDaysForSku !== null ? (float) $ageDaysForSku : null, $ageAdj);
                }
                $suggested = $suggestedStore->resolve(
                    $sku,
                    [
                        'age_points' => $agePoints,
                        'inv' => $inv,
                        'lp' => $lp,
                        'ship' => $temuShip,
                        'dil' => $dilPct,
                        'temu_l30' => $temuL30,
                        'cvr' => $cvrPercent,
                        'cvr60' => $cvr60,
                        'ads' => $adsPercent,
                        'margin' => $percentage,
                        'lmp' => $lmpInfo['raw'],
                    ],
                    $dilRules,
                    is_array($cvrAdj) ? $cvrAdj : null
                );
                $sprcDil = (float) ($suggested['sprc_dil'] ?? 0);
                $sprice = (float) ($suggested['sprice'] ?? 0);
                $sBasePrice = (float) ($suggested['s_base'] ?? 0);
                // S R Prc = S PRC × 0.88 (S PRC may be the LMP when capped). S Base is S R, or S R − $2.99 under $30.
                $sRPrice = TemuShopifySalesService::newTemuoneSRPrice($sprice);
                $spriceCap = [
                    'sprice' => $sprice,
                    'labels' => $suggested['labels'] ?? [],
                    'lmpAlert' => (bool) ($suggested['lmp_alert'] ?? false),
                ];

                // GPFT / GROI on the listing R Price (marketplace Temu margin).
                // SPFT / SGROI use the same 0.95 take-home as Sprc Dil. Dil + CVR
                // set SNROI; SGROI is live SPFT ÷ LP at that S PRC.
                // Price side = what Temu pays for the live base, the exact inverse of S Base Prc (S R Prc − $2.99 under $30),
                // so equal bases give equal GPFT/GROI/NPFT/NROI and SGPFT/SGROI/SNPFT/SNROI. Percentages and the Ads cut
                // are taken on the S PRC equivalent of that base (recovery ÷ 0.88), like the S side is taken on S PRC.
                $gpftRecovery = 0.0;
                if ($basePrice > 0) {
                    $withShip = round($basePrice + TemuShopifySalesService::NTO_SBASE_DEDUCT, 2);
                    $gpftRecovery = $withShip < TemuShopifySalesService::NTO_SBASE_SR_THRESHOLD ? $withShip : $basePrice;
                }
                $priceBasis = $gpftRecovery > 0 ? $gpftRecovery / TemuShopifySalesService::S_RECOVERY_RATE : 0.0;
                $gpftDollars = TemuShopifySalesService::computeGroiProfit($gpftRecovery, $percentage, $lp, $temuShip);
                $gpftPercent = ($gpftRecovery > 0 && $priceBasis > 0) ? round(($gpftDollars / $priceBasis) * 100, 2) : 0.0;
                $groiPercent = ($gpftRecovery > 0 && $lp > 0) ? round(($gpftDollars / $lp) * 100, 2) : 0.0;
                $spftDollars = ($sRPrice > 0)
                    ? ($sRPrice * $percentage) - $temuShip - $lp
                    : 0.0;
                $sgpftPercent = ($sRPrice > 0 && $sprice > 0) ? round(($spftDollars / $sprice) * 100, 2) : 0.0;
                $sroiPercent = ($sRPrice > 0 && $lp > 0) ? round(($spftDollars / $lp) * 100, 2) : 0.0;
                $sgroiPercent = $suggested['sgroi'];

                // NPFT = Gpft − (T Price × Ads%); SNPFT = SPFT − (S PRC × Ads%).
                $npftDollars = $gpftDollars - ($priceBasis * ($adsPercent / 100));
                $npftPercent = ($gpftRecovery > 0 && $priceBasis > 0) ? round(($npftDollars / $priceBasis) * 100, 2) : 0.0;
                $nroiPercent = ($gpftRecovery > 0 && $lp > 0) ? round(($npftDollars / $lp) * 100, 2) : 0.0;
                $snpftDollars = $spftDollars - ($sprice * ($adsPercent / 100));
                $snpftPercent = ($sRPrice > 0 && $sprice > 0) ? round(($snpftDollars / $sprice) * 100, 2) : 0.0;
                $snroiPercent = ($sRPrice > 0 && $lp > 0) ? round(($snpftDollars / $lp) * 100, 2) : 0.0;

                $result[] = [
                    'Parent' => $pm->parent,
                    'parent' => $pm->parent,
                    'sku' => $sku,
                    '(Child) sku' => $sku,
                    'INV' => $inv,
                    'inventory' => $inv,
                    'L30' => $ovL30,
                    'temu_l30' => $temuL30,
                    'temu_stock' => (float) ($temuMetric->quantity ?? 0),
                    'image_path' => TemuShopifySalesService::cpMasterImageUrl($pm, $values),
                    'temu_l45' => $temuL45,
                    'temu_l60' => $temuL60,
                    'temu_l7' => $temuL7,
                    'views' => $views,
                    'cvr_percent' => $cvrPercent,
                    'cvr_30' => $cvrPercent,
                    'cvr_45' => $cvr45,
                    'cvr_60' => $cvr60,
                    'Dil%' => $dilPct,
                    'lp' => $lp,
                    'LP_productmaster' => $lp,
                    'temu_ship' => $temuShip,
                    'Ship_productmaster' => $temuShip,
                    'percentage' => $percentage,
                    'base_price' => $basePrice,
                    'temu_goods_id' => $temuMetric && $temuMetric->goods_id ? (string) $temuMetric->goods_id : null,
                    'temu_sku_id' => $temuMetric && $temuMetric->sku_id ? (string) $temuMetric->sku_id : null,
                    'r_price' => $rPrice,
                    't_price' => $tPrice,
                    'temu_price' => $tPrice,
                    'recommended_base_price' => $recommendedBase > 0 ? round($recommendedBase, 2) : null,
                    'recommended_price' => $recommendedPrice > 0 ? $recommendedPrice : null,
                    'STANDARD_PRICE' => $stdPrc,
                    'a_price' => $amazonPrice,
                    'e_price' => $ebayPrice,
                    'e2_price' => $ebay2Price,
                    'lmp' => $lmpInfo['recovery'],
                    'lmp_raw' => $lmpInfo['raw'],
                    'lmp_link' => $lmpInfo['link'],
                    'lmp_entries' => $lmpInfo['entries'],
                    'sprc_dil' => $sprcDil > 0 ? $sprcDil : null,
                    'sprice' => $sprice > 0 ? $sprice : null,
                    'SPRICE' => $sprice > 0 ? $sprice : null,
                    's_base_price' => $sBasePrice > 0 ? $sBasePrice : null,
                    's_r_price' => $sRPrice > 0 ? $sRPrice : null,
                    'profit_percent' => $gpftPercent,
                    'roi_percent' => $groiPercent,
                    'sgpft_percent' => $sgpftPercent,
                    'sroi_percent' => $sroiPercent,
                    'sgroi_percent' => $sgroiPercent,
                    'nto_use_saved' => (bool) ($suggested['use_saved'] ?? false),
                    'nto_manual_sprice' => (bool) ($suggested['manual'] ?? false),
                    'nto_cleared' => (bool) ($suggested['cleared'] ?? false),
                    'nto_capped' => (bool) ($suggested['capped'] ?? false),
                    'nto_s_promo_base' => $suggested['s_promo_base'] ?? null,
                    'nto_pushed_base' => $suggested['pushed_base'] ?? null,
                    'nto_pushed_at' => $suggested['pushed_at'] ?? null,
                    'nto_push_status' => $suggested['push_status'] ?? null,
                    'nto_push_hold' => $suggested['push_hold'] ?? null,
                    'npft_percent' => $npftPercent,
                    'nroi_percent' => $nroiPercent,
                    'snpft_percent' => $snpftPercent,
                    'snroi_percent' => $snroiPercent,
                    'sprice_labels' => $spriceCap['labels'],
                    'sprice_lmp_alert' => $spriceCap['lmpAlert'],
                    'B Link' => $buyerLink,
                    'S Link' => $sellerLink,
                ];
            }

            $applied = $suggestedStore->pendingWriteCount();
            if (! $dryRun) {
                $suggestedStore->flush();
            }

            return [
                'rows' => $result,
                'stats' => [
                    'candidates' => count($result),
                    'applied' => $applied,
                    'reused' => max(0, count($result) - $applied),
                ],
            ];
    }

    public function saveLinks(Request $request)
    {
        $sku = trim((string) $request->input('sku'));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }

        $buyerLink = trim((string) $request->input('buyer_link', ''));
        $sellerLink = trim((string) $request->input('seller_link', ''));

        foreach (['buyer_link' => $buyerLink, 'seller_link' => $sellerLink] as $field => $val) {
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                return response()->json(['success' => false, 'message' => 'Invalid URL for ' . $field], 422);
            }
        }

        $status = TemuListingStatus::where('sku', $sku)->first();
        $rawValue = $status ? $status->getRawOriginal('value') : null;
        $existing = $status ? $status->value : [];
        if (!is_array($existing)) {
            $existing = is_string($rawValue) && $rawValue !== ''
                ? (json_decode($rawValue, true) ?: [])
                : [];
        }

        $existing['buyer_link'] = $buyerLink;
        $existing['seller_link'] = $sellerLink;

        TemuListingStatus::updateOrCreate(
            ['sku' => $sku],
            ['value' => $existing]
        );

        return response()->json([
            'success' => true,
            'buyer_link' => $buyerLink,
            'seller_link' => $sellerLink,
        ]);
    }

    /**
     * Amazon-style S PRC persist for /new-temuone: save 0 to clear, then the Dil SNROI $.
     */
    public function saveSprice(Request $request)
    {
        $updates = $request->input('updates');
        if (! is_array($updates)) {
            $sku = trim((string) $request->input('sku', ''));
            if ($sku === '') {
                return response()->json(['success' => false, 'message' => 'updates array required'], 422);
            }
            $updates = [[
                'sku' => $sku,
                'sprice' => $request->input('sprice'),
                'lp' => $request->input('lp'),
                'ship' => $request->input('ship'),
            ]];
        }

        $skus = [];
        foreach ($updates as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        $store = new NewTemuoneSuggestedPriceStore();
        $store->loadForSkus($skus);
        $cleared = 0;
        $saved = 0;
        foreach ($updates as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $sprice = (float) ($row['sprice'] ?? 0);
            if ($sprice > 0) {
                $store->writeExactSprice(
                    $sku,
                    $sprice,
                    (float) ($row['lp'] ?? 0),
                    (float) ($row['ship'] ?? 0),
                    (float) ($row['sprc_dil'] ?? 0),
                    is_array($row['labels'] ?? null) ? $row['labels'] : [],
                    ! empty($row['manual'])
                );
                $saved++;
            } else {
                // Only the Clear S PRC button sends cleared=true: those SKUs stay blank across reloads.
                // Other zero saves (Price Alerts edit, Match) keep "the rule takes over again".
                $store->clearSprice($sku, ! empty($row['cleared']));
                $cleared++;
            }
        }
        $store->flush();

        return response()->json([
            'success' => true,
            'cleared' => $cleared,
            'saved' => $saved,
        ]);
    }

    /**
     * The page paints S Promo Base Prc (Std − 12% − Disc − ship disc). Save it so the headless push can send it.
     */
    public function savePromoBase(Request $request)
    {
        $updates = $request->input('updates');
        if (! is_array($updates)) {
            return response()->json(['success' => false, 'message' => 'updates array required'], 422);
        }
        $items = [];
        foreach ($updates as $row) {
            if (! is_array($row)) {
                continue;
            }
            $items[] = ['sku' => (string) ($row['sku'] ?? ''), 'promo_base' => (float) ($row['promo_base'] ?? 0)];
        }
        $saved = NewTemuoneSuggestedPriceStore::savePromoBases($items);

        return response()->json(['success' => true, 'saved' => $saved]);
    }

    /**
     * Units per SKU from temu_orders for one window.
     *
     * TemuShopifySalesService::getOrdersTableRows() answers the same question, but it
     * hydrates every order model and joins product masters, metrics and margins to build
     * a full row per order — two windows of that exhausted a 128 MB request. The window,
     * the cancel filter and the SKU (ext_code, falling back to display_sku) match it
     * exactly; only the summing moved into SQL.
     *
     * @return array<string, int> raw order SKU => units
     */
    private function temuOrderQtyBySku(Carbon $start, Carbon $end): array
    {
        if (! $this->hasTable('temu_orders')) {
            return [];
        }

        $appTz = config('app.timezone');

        // Grouped on the raw columns rather than the fallback expression: ONLY_FULL_GROUP_BY
        // rejects grouping by an expression containing a literal. One row per SKU pair.
        $rows = TemuOrder::query()
            ->whereBetween('parent_order_time', [
                $start->copy()->setTimezone($appTz),
                $end->copy()->setTimezone($appTz),
            ])
            ->where(function ($q) {
                $q->whereNull('order_status_text')
                    ->orWhereRaw('UPPER(order_status_text) NOT IN (?, ?)', ['CANCELED', 'CANCELLED']);
            })
            ->selectRaw('ext_code, display_sku, SUM(quantity) as units')
            ->groupBy('ext_code', 'display_sku')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row->ext_code ?? ''));
            if ($sku === '') {
                $sku = trim((string) ($row->display_sku ?? ''));
            }
            if ($sku === '') {
                continue;
            }
            $out[$sku] = ($out[$sku] ?? 0) + (int) $row->units;
        }

        return $out;
    }

    /**
     * Same MOQ /forecast.analysis shows: forecast_analysis.approved_qty when it is set,
     * otherwise product_master Values.moq.
     *
     * @param  array<string, mixed>  $approvedBySku
     */
    private function forecastMoq(string $sku, array $values, array $approvedBySku): ?float
    {
        $master = null;
        foreach ($values as $key => $value) {
            if (strtolower((string) $key) === 'moq' && $value !== '' && $value !== null && is_numeric($value)) {
                $master = (float) $value;
                break;
            }
        }
        $key = $this->forecastSkuKey($sku);
        $approved = $key !== '' ? ($approvedBySku[$key] ?? $approvedBySku[str_replace(' ', '', $key)] ?? null) : null;
        $raw = ($approved !== null && $approved !== '') ? $approved : $master;
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return round((float) $raw, 2);
    }

    /**
     * approved_qty keyed the same way Forecast Analysis matches a SKU.
     * Several rows for one SKU: prefer a stage, then an nr, then the first row.
     *
     * @return array<string, mixed>
     */
    private function forecastApprovedQtyBySku(): array
    {
        if (! $this->hasTable('forecast_analysis')) {
            return [];
        }
        $groups = [];
        foreach (DB::table('forecast_analysis')->get(['sku', 'approved_qty', 'stage', 'nr']) as $row) {
            $key = $this->forecastSkuKey($row->sku ?? '');
            if ($key === '') {
                continue;
            }
            $groups[$key][] = $row;
        }
        $out = [];
        foreach ($groups as $key => $group) {
            $pick = $group[0];
            foreach ($group as $row) {
                if (trim((string) ($row->stage ?? '')) !== '') {
                    $pick = $row;
                    break;
                }
            }
            if (trim((string) ($pick->stage ?? '')) === '') {
                foreach ($group as $row) {
                    if (trim((string) ($row->nr ?? '')) !== '') {
                        $pick = $row;
                        break;
                    }
                }
            }
            $out[$key] = $pick->approved_qty;
            $out[str_replace(' ', '', $key)] = $pick->approved_qty;
        }

        return $out;
    }

    private function forecastSkuKey(mixed $sku): string
    {
        $sku = strtoupper(trim((string) $sku));
        if ($sku === '') {
            return '';
        }
        $sku = preg_replace('/\s+/u', ' ', $sku) ?? $sku;
        $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku) ?? $sku;

        return trim($sku);
    }

    private function productMasterLp(array $values, ProductMaster $pm): float
    {
        foreach ($values as $k => $v) {
            if (strtolower((string) $k) === 'lp' && is_numeric($v)) {
                return (float) $v;
            }
        }
        if (isset($pm->lp) && is_numeric($pm->lp)) {
            return (float) $pm->lp;
        }
        if (isset($pm->LP) && is_numeric($pm->LP)) {
            return (float) $pm->LP;
        }

        return 0.0;
    }

    /**
     * @param  iterable<int, object>  $rows
     * @return array<string, float>
     */
    private function buildPriceLookup(iterable $rows, callable $normalizeSku, callable $valueFn): array
    {
        $out = [];
        foreach ($rows as $row) {
            $val = $valueFn($row);
            if (! is_numeric($val) || (float) $val <= 0) {
                continue;
            }
            $rounded = round((float) $val, 2);
            $raw = trim((string) ($row->sku ?? ''));
            if ($raw === '') {
                continue;
            }
            $out[$raw] = $rounded;
            $out[strtoupper($raw)] = $rounded;
            $norm = $normalizeSku($raw);
            if ($norm !== '') {
                $out[$norm] = $rounded;
            }
        }

        return $out;
    }

    private function lookupMappedPrice(array $map, string $sku, callable $normalizeSku): float
    {
        $raw = trim($sku);
        if ($raw === '') {
            return 0.0;
        }

        return (float) ($map[$raw] ?? $map[strtoupper($raw)] ?? $map[$normalizeSku($raw)] ?? 0);
    }

    /**
     * Std Prc for one SKU (amazon_data_view.STANDARD_PRICE, same value as the Std Prc column).
     * Falls back to the SKUs linked to it in the LMP group. Used as the Temu cross (list) price on push.
     */
    public function standardPriceForSku(string $sku): ?float
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $this->lmpSkuGroupService->prepareForSkus([$sku]);
        $candidates = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            array_merge([$sku], $this->lmpSkuGroupService->groupContaining($sku))
        ))));

        $byUpper = [];
        foreach (AmazonDataView::whereIn('sku', $candidates)->get(['sku', 'value']) as $adv) {
            $val = is_array($adv->value)
                ? $adv->value
                : (json_decode((string) ($adv->value ?? ''), true) ?: []);
            $std = $val['STANDARD_PRICE'] ?? null;
            if (is_numeric($std) && (float) $std > 0) {
                $byUpper[strtoupper(trim((string) $adv->sku))] = round((float) $std, 2);
            }
        }
        foreach ($candidates as $candidate) {
            $hit = $byUpper[strtoupper($candidate)] ?? null;
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * Same Std Prc source as /temu2-decrease: amazon_data_view.STANDARD_PRICE.
     */
    private function buildStdPriceLookup(array $skus, callable $normalizeSku): \Closure
    {
        $stdLookupSkus = $skus;
        foreach ($skus as $pageSku) {
            foreach ($this->lmpSkuGroupService->groupContaining((string) $pageSku) as $memberSku) {
                $stdLookupSkus[] = $memberSku;
            }
        }
        $stdLookupSkus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $stdLookupSkus
        ))));

        $amazonStandardPrices = [];
        $indexAmazonStdPrc = function ($skuKey, $std) use (&$amazonStandardPrices, $normalizeSku) {
            if (! is_numeric($std) || (float) $std <= 0) {
                return;
            }
            $rounded = round((float) $std, 2);
            $raw = trim((string) $skuKey);
            if ($raw === '') {
                return;
            }
            $amazonStandardPrices[$raw] = $rounded;
            $amazonStandardPrices[strtoupper($raw)] = $rounded;
            $norm = $normalizeSku($raw);
            if ($norm !== '') {
                $amazonStandardPrices[$norm] = $rounded;
            }
        };

        foreach (array_chunk($stdLookupSkus, 500) as $chunk) {
            foreach (AmazonDataView::whereIn('sku', $chunk)->get(['sku', 'value']) as $adv) {
                $val = is_array($adv->value)
                    ? $adv->value
                    : (json_decode((string) ($adv->value ?? ''), true) ?: []);
                $indexAmazonStdPrc($adv->sku, $val['STANDARD_PRICE'] ?? null);
            }
        }

        $normalizedStdSet = [];
        foreach ($stdLookupSkus as $s) {
            $n = $normalizeSku($s);
            if ($n !== '') {
                $normalizedStdSet[$n] = true;
            }
        }
        if ($normalizedStdSet !== []) {
            $matchedAmazonSkus = [];
            foreach (AmazonDataView::query()->pluck('sku') as $asku) {
                $n = $normalizeSku($asku);
                if ($n !== '' && isset($normalizedStdSet[$n])) {
                    $matchedAmazonSkus[] = $asku;
                }
            }
            foreach (array_chunk(array_values(array_unique($matchedAmazonSkus)), 500) as $chunk) {
                foreach (AmazonDataView::whereIn('sku', $chunk)->get(['sku', 'value']) as $adv) {
                    $n = $normalizeSku($adv->sku);
                    $val = is_array($adv->value)
                        ? $adv->value
                        : (json_decode((string) ($adv->value ?? ''), true) ?: []);
                    $indexAmazonStdPrc($adv->sku, $val['STANDARD_PRICE'] ?? null);
                    $indexAmazonStdPrc($n, $val['STANDARD_PRICE'] ?? null);
                }
            }
        }

        return function ($candidate) use ($amazonStandardPrices, $normalizeSku) {
            $raw = trim((string) $candidate);
            if ($raw === '') {
                return null;
            }

            return $amazonStandardPrices[$raw]
                ?? $amazonStandardPrices[strtoupper($raw)]
                ?? $amazonStandardPrices[$normalizeSku($raw)]
                ?? null;
        };
    }

    /**
     * Same LMP as /temu2-decrease: lowest Price+Delivery from temu_lmp (Sku Link group).
     *
     * @param  array<string, TemuLmp>  $temuLmpByNormalizedSku
     * @return array{raw: float|null, recovery: float|null, link: string|null, entries: list<array>}
     */
    private function resolveTemu2Lmp(string $sku, array $temuLmpByNormalizedSku, callable $normalizeSku): array
    {
        $linkedLmpSkus = $this->lmpSkuGroupService->groupContaining($sku);
        if ($linkedLmpSkus === []) {
            $linkedLmpSkus = [$sku];
        }

        $lmpEntries = [];
        foreach ($linkedLmpSkus as $linkedSku) {
            $temuLmpRow = $temuLmpByNormalizedSku[$normalizeSku($linkedSku)] ?? null;
            if (! $temuLmpRow) {
                continue;
            }
            foreach ($this->extractTemuLmpEntries($temuLmpRow) as $e) {
                if (! is_array($e)) {
                    continue;
                }
                $e['source_sku'] = (string) ($temuLmpRow->sku ?? $linkedSku);
                $lmpEntries[] = $e;
            }
        }
        $lmpEntries = $this->dedupeTemuLmpEntries($lmpEntries);
        $temuLmpRow = $temuLmpByNormalizedSku[$normalizeSku($sku)] ?? null;

        $activeEntries = array_values(array_filter($lmpEntries, fn ($e) => empty($e['ignored'])));
        $prices = [];
        foreach ($activeEntries as $e) {
            $eff = $this->temuLmpEntryEffectivePrice($e);
            if ($eff !== null) {
                $prices[] = $eff;
            }
        }
        $lmpRaw = count($prices) > 0 ? min($prices) : null;
        $lmpLink = null;
        if ($lmpRaw !== null) {
            foreach ($activeEntries as $e) {
                $eff = $this->temuLmpEntryEffectivePrice($e);
                if ($eff !== null && round($eff, 2) === round((float) $lmpRaw, 2)) {
                    $lmpLink = $e['link'] ?? null;
                    break;
                }
            }
        }
        if ($lmpRaw === null && $lmpEntries === [] && $temuLmpRow) {
            $legacy = $temuLmpRow->lmp;
            $lmpRaw = ($legacy !== null && $legacy !== '' && is_numeric($legacy)) ? (float) $legacy : null;
            $lmpLink = $temuLmpRow->lmp_link;
        }

        return [
            'raw' => $lmpRaw,
            'recovery' => $this->temuLmpRecoveryPrice($lmpRaw),
            'link' => $lmpLink,
            'entries' => $lmpEntries,
        ];
    }

    private function extractTemuLmpEntries(?TemuLmp $temuLmpRow): array
    {
        if (! $temuLmpRow) {
            return [];
        }

        $entries = $temuLmpRow->lmp_entries;
        if (is_array($entries)) {
            return array_values($entries);
        }

        $lmpEntries = [];
        if ($temuLmpRow->lmp !== null || $temuLmpRow->lmp_link) {
            $lmpEntries[] = ['price' => $temuLmpRow->lmp, 'link' => $temuLmpRow->lmp_link];
        }
        if ($temuLmpRow->lmp_2 !== null || $temuLmpRow->lmp_link_2) {
            $lmpEntries[] = ['price' => $temuLmpRow->lmp_2, 'link' => $temuLmpRow->lmp_link_2];
        }

        return $lmpEntries;
    }

    private function temuLmpEntryEffectivePrice(?array $entry): ?float
    {
        if (! is_array($entry)) {
            return null;
        }
        $price = $entry['price'] ?? null;
        if ($price === null || $price === '' || ! is_numeric($price)) {
            return null;
        }
        $p = (float) $price;
        if (! ($p > 0) && $p !== 0.0) {
            return null;
        }
        $delivery = $entry['delivery'] ?? 0;
        $d = (is_numeric($delivery) && (float) $delivery > 0) ? (float) $delivery : 0.0;
        if ($d <= 0 && $p < 27) {
            $d = 2.99;
        }

        return round($p + $d, 2);
    }

    private function temuLmpRecoveryPrice($price): ?float
    {
        if ($price === null || $price === '' || ! is_numeric($price)) {
            return null;
        }
        $p = (float) $price;
        if (! ($p > 0)) {
            return null;
        }
        if ($p <= 27) {
            return round(($p * 0.85) + 2.99, 2);
        }

        return round($p * 0.85, 2);
    }

    private function dedupeTemuLmpEntries(array $entries): array
    {
        $seen = [];
        $out = [];

        foreach ($entries as $entry) {
            $price = $entry['price'] ?? null;
            $link = strtoupper(trim((string) ($entry['link'] ?? '')));
            $key = (string) $price.'|'.$link;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $entry;
        }

        usort($out, function ($a, $b) {
            $pa = ($a['price'] ?? null) !== null && $a['price'] !== '' ? (float) $a['price'] : PHP_FLOAT_MAX;
            $pb = ($b['price'] ?? null) !== null && $b['price'] !== '' ? (float) $b['price'] : PHP_FLOAT_MAX;

            return $pa <=> $pb;
        });

        return $out;
    }
}
