<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\VintedDataView;
use App\Models\VintedListingStatus;
use App\Models\VintedPricing;
use App\Models\VintedSalesData;
use App\Models\VintedSkuCompetitor;
use App\Models\LmpCompetitorHistory;
use App\Models\ProductMaster;
use App\Services\LmpSkuGroupService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Vinted Analytics — same profit formula as /vinted pricing and other marketplaces.
 * unit profit = (price × margin) − LP. Ship is not used.
 * Overlay: vinted_pricing. L30/sales from /vinted/sheet (vinted_sales_data).
 */
class VintedAnalyticsController extends DepopStyleAnalyticsController
{
    private const SOP_SHEET_SKU = '__VINTED_SOP_SHEET__';

    protected static function pricingModelClass(): string
    {
        return VintedPricing::class;
    }

    protected static function viewName(): string
    {
        return 'market-places.vinted_analytics';
    }

    protected static function csvPrefix(): string
    {
        return 'vinted_pricing';
    }

    protected static function marketplaceNames(): array
    {
        return ['vinted'];
    }

    protected static function defaultMarginPercent(): float
    {
        return 95.0;
    }

    protected static function channelLogName(): string
    {
        return 'Vinted analytics';
    }

    protected static function shipCostForProfit($pm): float
    {
        // Ship is not used on /vinted/analytics — all prices and profit are shown without it.
        return 0.0;
    }

    public function pricingView()
    {
        return view(static::viewName(), [
            'marginPercent' => static::marginPercent(),
            'sopSheetUrl' => $this->loadSopSheetUrl(),
        ]);
    }

    public function getColumnVisibility(Request $request)
    {
        return response()->json(Cache::get($this->columnVisibilityCacheKey(), []));
    }

    public function setColumnVisibility(Request $request)
    {
        $visibility = $request->input('visibility', []);
        if (! is_array($visibility)) {
            $visibility = [];
        }
        Cache::put($this->columnVisibilityCacheKey(), $visibility, now()->addDays(365));

        return response()->json(['success' => true]);
    }

    private function columnVisibilityCacheKey(): string
    {
        return 'vinted_analytics_tabulator_column_visibility_' . (auth()->id() ?? 'guest');
    }

    public function getPricingData(Request $request)
    {
        $response = parent::getPricingData($request);
        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $payload = $response->getData(true);
        if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
            return $response;
        }

        $payload['data'] = $this->attachStoredOpSprice($payload['data']);
        $payload['data'] = $this->attachStandardPrice($payload['data']);
        $payload['data'] = $this->attachLmp($payload['data']);
        $payload['data'] = $this->applyLatestSheetPrice($payload['data']);
        $payload['data'] = $this->attachVintedL7($payload['data']);
        $payload['data'] = $this->attachOrderStatus($payload['data']);
        $payload['sheet_l30_qty'] = $this->sheetL30Qty();

        return response()->json($payload);
    }

    /**
     * V L7 = units sold in the last 7 Pacific days (vinted_sales_data) — feeds "V L7 Sold" and "PV L30".
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachVintedL7(array $rows): array
    {
        $l7Map = [];
        try {
            if (Schema::hasTable('vinted_sales_data')) {
                [$l7Start, $l7End] = \App\Support\Marketplace\SoldWindows::bounds(7, 0);
                $l7Map = \App\Support\Marketplace\SoldWindows::sumBySku(
                    \Illuminate\Support\Facades\DB::table('vinted_sales_data')
                        ->whereNotNull('sku_code')
                        ->where('sku_code', '!=', '')
                        ->whereBetween('sale_date', [$l7Start->toDateString(), $l7End->toDateString()]),
                    'sku_code',
                    'quantity'
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Vinted V L7 lookup failed: ' . $e->getMessage());
        }

        foreach ($rows as &$row) {
            $row['V L7'] = \App\Support\Marketplace\SoldWindows::lookup($l7Map, (string) ($row['sku'] ?? ''));
        }
        unset($row);

        return $rows;
    }

    /**
     * Order Status = status of the latest order per SKU on /vinted/sheet, from the manual
     * confirmations: Delivered (Delivery Conf = Yes), Paid (Pmt Recd Conf = Yes), else Pending.
     * SKUs with no order on the sheet get an empty status.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachOrderStatus(array $rows): array
    {
        $status = [];
        try {
            if (Schema::hasTable('vinted_sales_data')) {
                $hasPmt = Schema::hasColumn('vinted_sales_data', 'pmt_recd_conf');
                $hasDel = Schema::hasColumn('vinted_sales_data', 'delivery_conf');
                $cols = ['sku_code'];
                if ($hasPmt) {
                    $cols[] = 'pmt_recd_conf';
                }
                if ($hasDel) {
                    $cols[] = 'delivery_conf';
                }

                VintedSalesData::query()
                    ->whereNotNull('sku_code')
                    ->where('sku_code', '!=', '')
                    ->orderByDesc('sale_date')
                    ->orderByDesc('id')
                    ->get($cols)
                    ->each(function ($r) use (&$status, $hasPmt, $hasDel) {
                        $key = strtoupper(trim((string) $r->sku_code));
                        if ($key === '' || isset($status[$key])) {
                            return;
                        }
                        $delivered = $hasDel && strcasecmp(trim((string) $r->delivery_conf), 'Yes') === 0;
                        $paid = $hasPmt && strcasecmp(trim((string) $r->pmt_recd_conf), 'Yes') === 0;
                        $status[$key] = $delivered ? 'Delivered' : ($paid ? 'Paid' : 'Pending');
                    });
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Vinted order status lookup failed: ' . $e->getMessage());
        }

        foreach ($rows as &$row) {
            $row['order_status'] = $status[strtoupper(trim((string) ($row['sku'] ?? '')))] ?? '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Most recent unit sale price per SKU on /vinted/sheet (latest sale_date, then newest row).
     *
     * @return array<string, float> keyed by uppercase SKU
     */
    private function latestSheetPriceBySku(): array
    {
        if (! Schema::hasTable('vinted_sales_data')) {
            return [];
        }

        $out = [];
        VintedSalesData::query()
            ->whereNotNull('sku_code')
            ->where('sku_code', '!=', '')
            ->where('item_price', '>', 0)
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->get(['sku_code', 'item_price'])
            ->each(function ($row) use (&$out) {
                $key = strtoupper(trim((string) $row->sku_code));
                if ($key !== '' && ! isset($out[$key])) {
                    $out[$key] = round((float) $row->item_price, 2);
                }
            });

        return $out;
    }

    /**
     * Price column: the latest sale price from /vinted/sheet when the SKU has one, otherwise the
     * price already on the row (vinted_pricing). Profit / GPFT / GROI follow the price shown.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function applyLatestSheetPrice(array $rows): array
    {
        $latest = $this->latestSheetPriceBySku();
        if ($latest === []) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $price = $latest[strtoupper(trim((string) ($row['sku'] ?? '')))] ?? null;
            if ($price === null || $price <= 0) {
                continue;
            }

            $lp = (float) ($row['lp'] ?? 0);
            $margin = (float) ($row['_margin'] ?? static::marginFactor());
            $ship = (float) ($row['ship'] ?? 0);
            $profit = static::unitProfit($price, $lp, $margin, $ship);
            $gpft = static::gpftPercent($price, $lp, $margin, $ship);
            $groi = static::groiPercent($price, $lp, $margin, $ship);

            $row['price'] = $price;
            $row['price_source'] = 'sheet';
            $row['profit'] = round($profit, 2);
            $row['Profit'] = round($profit, 2);
            $row['gpft'] = $gpft;
            $row['GPFT%'] = $gpft;
            $row['groi'] = $groi;
            $row['ROI%'] = $groi;
            $row['NROI'] = $groi;
            $row['missing'] = '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Total units sold in the L30 window straight from /vinted/sheet (vinted_sales_data),
     * every row counted — including rows with no SKU or a SKU missing from this table.
     */
    private function sheetL30Qty(): int
    {
        $window = VintedController::l30Window();
        if ($window === null) {
            return 0;
        }
        [$l30Start, $l30End] = $window;

        $qty = 0;
        VintedSalesData::query()
            ->whereBetween('sale_date', [$l30Start, $l30End])
            ->get(['quantity'])
            ->each(function ($row) use (&$qty) {
                $qty += max(1, (int) ($row->quantity ?: 1));
            });

        return $qty;
    }

    /**
     * Std Prc column: Amazon STANDARD_PRICE (amazon_data_view) of the exact SKU, same as /alibaba-analytics and
     * /doba-tabulator. A SKU with none inherits the Std Prc of its Sku Link LMP group.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachStandardPrice(array $rows): array
    {
        $skus = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        if ($skus === []) {
            return $rows;
        }

        try {
            $std = $this->amazonStdBySku($skus);
        } catch (\Throwable $e) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $value = $std[$this->stdKey((string) ($row['sku'] ?? ''))] ?? null;
            $row['STANDARD_PRICE'] = $value;
            $row['standard_price'] = $value;
        }
        unset($row);

        return $rows;
    }

    private function stdKey(string $sku): string
    {
        return \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, float> keyed by stdKey()
     */
    private function amazonStdBySku(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $s) {
            $k = $this->stdKey($s);
            if ($k !== '') {
                $wanted[$k] = $s;
            }
        }
        if ($wanted === [] || ! Schema::hasTable('amazon_data_view')) {
            return [];
        }

        $all = [];
        $rows = \Illuminate\Support\Facades\DB::table('amazon_data_view')
            ->select('sku')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(value, '$.STANDARD_PRICE')) as std_price")
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get();
        foreach ($rows as $row) {
            if (is_numeric($row->std_price ?? null) && (float) $row->std_price > 0) {
                $all[$this->stdKey((string) $row->sku)] = round((float) $row->std_price, 2);
            }
        }

        $out = [];
        $missing = [];
        foreach ($wanted as $k => $raw) {
            if (isset($all[$k])) {
                $out[$k] = $all[$k];
            } else {
                $missing[$k] = $raw;
            }
        }

        if ($missing !== []) {
            try {
                $groups = app(\App\Services\LmpSkuGroupService::class);
                $groups->prepareForSkus(array_values($wanted));
                foreach ($missing as $k => $raw) {
                    foreach ($groups->groupContaining($raw) as $member) {
                        $mk = $this->stdKey((string) $member);
                        if (isset($all[$mk])) {
                            $out[$k] = $all[$mk];
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // keep exact matches only
            }
        }

        return $out;
    }

    public function saveOpSprice(Request $request)
    {
        $request->validate([
            'sku' => 'required|string',
            'op_sprice' => 'nullable|numeric',
        ]);

        $sku = trim((string) $request->input('sku'));
        if ($sku === '' || stripos($sku, 'PARENT') === 0) {
            return response()->json(['success' => false, 'message' => 'Invalid SKU'], 422);
        }

        if (! Schema::hasTable('vinted_data_views')) {
            return response()->json([
                'success' => false,
                'message' => 'Vinted OP table is missing. Run the vinted_data_views migration.',
            ], 503);
        }

        $opSprice = static::normalizeOpSprice($request->input('op_sprice'));
        $this->persistOpSprice($sku, $opSprice);

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'op_sprice' => $opSprice,
        ]);
    }

    public function saveSopSheet(Request $request)
    {
        $url = trim((string) $request->input('url', ''));
        if ($url !== '' && ! filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json([
                'success' => false,
                'message' => 'Enter a valid Google Sheet or Doc URL.',
            ], 422);
        }

        if (! Schema::hasTable('vinted_data_views')) {
            return response()->json([
                'success' => false,
                'message' => 'Vinted OP table is missing. Run the vinted_data_views migration.',
            ], 503);
        }

        $view = VintedDataView::firstOrNew(['sku' => self::SOP_SHEET_SKU]);
        $value = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);
        if ($url === '') {
            unset($value['sop_sheet_url']);
        } else {
            $value['sop_sheet_url'] = $url;
        }
        $view->value = $value;
        $view->save();

        return response()->json([
            'success' => true,
            'url' => $url,
        ]);
    }

    /**
     * Offer Sprice profit, same shape as other marketplace OP metrics.
     * SGPFT = ((price × margin − ship − LP) / price) × 100.
     *
     * @return array{sgpft: float, sgroi: float, spft: float, snroi: float}
     */
    public static function opProfitMetrics(?float $opSprice, float $lp, float $margin, float $adsPct = 0.0, float $ship = 0.0): array
    {
        if ($opSprice === null || $opSprice <= 0) {
            return ['sgpft' => 0.0, 'sgroi' => 0.0, 'spft' => 0.0, 'snroi' => 0.0];
        }

        $ship = max(0.0, $ship);
        $sgpft = (($opSprice * $margin - $lp - $ship) / $opSprice) * 100;
        $sgroi = $lp > 0 ? (($opSprice * $margin - $lp - $ship) / $lp) * 100 : 0.0;
        $spft = $sgpft - $adsPct;
        $snroi = $lp > 0
            ? (($opSprice * $margin - $lp - $ship - $opSprice * ($adsPct / 100)) / $lp) * 100
            : 0.0;

        return [
            'sgpft' => round($sgpft, 2),
            'sgroi' => round($sgroi, 2),
            'spft' => round($spft, 2),
            'snroi' => round($snroi, 2),
        ];
    }

    public static function normalizeOpSprice(mixed $raw): ?float
    {
        if ($raw === null || $raw === '' || ! is_numeric($raw) || (float) $raw <= 0) {
            return null;
        }

        return round((float) $raw, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachStoredOpSprice(array $rows): array
    {
        $skus = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        $fromStatus = $this->opSpriceMap(VintedListingStatus::class, 'vinted_listing_statuses', $skus);
        $fromView = $this->opSpriceMap(VintedDataView::class, 'vinted_data_views', $skus);

        foreach ($rows as &$row) {
            $key = strtoupper(trim((string) ($row['sku'] ?? '')));
            $opSprice = $fromStatus[$key] ?? $fromView[$key] ?? null;
            $lp = (float) ($row['lp'] ?? 0);
            $ship = 0.0;
            $margin = (float) ($row['_margin'] ?? static::marginFactor());
            $metrics = static::opProfitMetrics($opSprice, $lp, $margin, 0.0, $ship);
            $row['op_sprice'] = $opSprice;
            $row['OP_SPRICE'] = $opSprice;
            $row['OP_SGPFT'] = $metrics['sgpft'];
            $row['OP_SGROI'] = $metrics['sgroi'];
            $row['OP_SPFT'] = $metrics['spft'];
            $row['OP_SNROI'] = $metrics['snroi'];
        }
        unset($row);

        return $rows;
    }

    /**
     * OP is stored on vinted_data_views and vinted_listing_statuses.
     * It never writes vinted_pricing.sprice.
     */
    private function persistOpSprice(string $sku, ?float $opSprice): void
    {
        if (Schema::hasTable('vinted_listing_statuses')) {
            $status = VintedListingStatus::firstOrNew(['sku' => $sku]);
            $value = is_array($status->value)
                ? $status->value
                : (json_decode((string) $status->value, true) ?: []);
            if ($opSprice === null) {
                unset($value['op_sprice']);
            } else {
                $value['op_sprice'] = $opSprice;
            }
            $status->value = $value;
            $status->save();
        }

        $view = VintedDataView::firstOrNew(['sku' => $sku]);
        $viewVal = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);
        if ($opSprice === null) {
            unset($viewVal['OP_SPRICE'], $viewVal['op_sprice']);
        } else {
            $viewVal['OP_SPRICE'] = $opSprice;
            $viewVal['op_sprice'] = $opSprice;
        }
        $view->value = $viewVal;
        $view->save();
    }

    /**
     * @param  class-string  $modelClass
     * @param  list<string>  $skus
     * @return array<string, float>
     */
    private function opSpriceMap(string $modelClass, string $table, array $skus): array
    {
        if ($skus === [] || ! Schema::hasTable($table)) {
            return [];
        }

        $out = [];
        foreach ($modelClass::whereIn('sku', $skus)->get(['sku', 'value']) as $row) {
            $val = is_array($row->value)
                ? $row->value
                : (json_decode((string) ($row->value ?? ''), true) ?: []);
            $stored = $val['OP_SPRICE'] ?? $val['op_sprice'] ?? null;
            if (is_numeric($stored) && (float) $stored > 0) {
                $out[strtoupper(trim((string) $row->sku))] = round((float) $stored, 2);
            }
        }

        return $out;
    }

    private function loadSopSheetUrl(): string
    {
        if (! Schema::hasTable('vinted_data_views')) {
            return '';
        }

        $view = VintedDataView::where('sku', self::SOP_SHEET_SKU)->first();
        if (! $view) {
            return '';
        }

        $value = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);

        return trim((string) ($value['sop_sheet_url'] ?? ''));
    }

    /**
     * @return array<string, array{qty: int, sales: float}>
     */
    public static function salesL30BySku(): array
    {
        // Same window as Active Channel Master and /vinted/pricing: 30 days ending Pacific yesterday.
        $window = VintedController::l30Window();
        if ($window === null) {
            return [];
        }
        [$l30Start, $l30End] = $window;

        $rows = VintedSalesData::query()
            ->whereNotNull('sku_code')
            ->where('sku_code', '!=', '')
            ->whereBetween('sale_date', [$l30Start, $l30End])
            ->get(['sku_code', 'quantity', 'item_price']);

        $out = [];
        foreach ($rows as $row) {
            $key = strtoupper(trim((string) $row->sku_code));
            if ($key === '') {
                continue;
            }
            $qty = (int) ($row->quantity ?: 1);
            if ($qty < 1) {
                $qty = 1;
            }
            $sales = ((float) $row->item_price) * $qty;
            if (! isset($out[$key])) {
                $out[$key] = ['qty' => 0, 'sales' => 0.0];
            }
            $out[$key]['qty'] += $qty;
            $out[$key]['sales'] += $sales;
        }

        return $out;
    }

    // ───────────────────────── LMP (competitors) ─────────────────────────

    private function isParentRowArray(array $row): bool
    {
        return ! empty($row['is_parent'])
            || ! empty($row['is_parent_summary'])
            || stripos(trim((string) ($row['sku'] ?? '')), 'PARENT') === 0;
    }

    /** @return array<string, mixed> */
    private static function emptyLmpFields(): array
    {
        return [
            'lmp_price' => null,
            'lmp_link' => null,
            'lmp_item_id' => null,
            'lmp_title' => null,
            'lmp_entries' => [],
            'lmp_entries_total' => 0,
            'linked_lmp_skus' => [],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $entries
     * @return array<string, mixed>
     */
    private static function lmpFieldsFromEntries($entries, array $linked): array
    {
        $entries = VintedSkuCompetitor::dedupeByItemId($entries)
            ->filter(fn ($e) => (float) ($e->total_price ?? 0) > 0)
            ->values();
        $lowest = $entries->first(fn ($e) => empty($e->ignored)) ?: $entries->first();

        return [
            'lmp_price' => ($lowest && is_numeric($lowest->total_price)) ? (float) $lowest->total_price : null,
            'lmp_link' => $lowest->product_link ?? null,
            'lmp_item_id' => $lowest->item_id ?? null,
            'lmp_title' => $lowest->product_title ?? null,
            'lmp_entries' => $entries->map(fn ($e) => [
                'id' => $e->id,
                'item_id' => $e->item_id,
                'price' => (float) ($e->price ?? 0),
                'shipping_cost' => (float) ($e->shipping_cost ?? 0),
                'total_price' => (float) ($e->total_price ?? 0),
                'ignored' => (bool) ($e->ignored ?? false),
                'link' => $e->product_link,
                'title' => $e->product_title,
                'image' => $e->image ?? null,
            ])->all(),
            'lmp_entries_total' => $entries->count(),
            'linked_lmp_skus' => $linked,
        ];
    }

    /**
     * LMP column: lowest non-ignored competitor total across the SKU's Sku Link LMP group.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachLmp(array $rows): array
    {
        $skus = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '' && ! $this->isParentRowArray($row)) {
                $skus[] = $sku;
            }
        }

        $groups = null;
        try {
            $groups = app(LmpSkuGroupService::class);
            $groups->prepareForSkus($skus);
        } catch (\Throwable $e) {
            Log::warning('Vinted LMP group lookup failed: ' . $e->getMessage());
            $groups = null;
        }

        $details = collect();
        try {
            if (Schema::hasTable('vinted_sku_competitors')) {
                $details = VintedSkuCompetitor::buildGroupedLookup('vinted');
            }
        } catch (\Throwable $e) {
            Log::warning('Vinted LMP lookup failed: ' . $e->getMessage());
        }

        foreach ($rows as &$row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || $this->isParentRowArray($row)) {
                $row = array_merge($row, self::emptyLmpFields());
                continue;
            }

            $linked = [$sku];
            try {
                $group = $groups ? $groups->groupContaining($sku) : [];
                if ($group !== []) {
                    $linked = array_values(array_unique(array_filter(array_map('trim', $group))));
                }
            } catch (\Throwable $e) {
                // keep the SKU alone
            }

            $entries = collect();
            foreach ($linked as $member) {
                foreach (VintedSkuCompetitor::resolveLookupKeys((string) $member) as $key) {
                    $found = $details->get($key);
                    if ($found && $found->isNotEmpty()) {
                        $entries = $entries->merge($found);
                    }
                }
            }

            $row = array_merge($row, self::lmpFieldsFromEntries($entries, $linked));
        }
        unset($row);

        return $rows;
    }

    public function getLmpData(Request $request)
    {
        try {
            $sku = trim((string) $request->input('sku'));
            if ($sku === '') {
                return response()->json(['error' => 'SKU is required'], 400);
            }
            $linkedSkus = $request->input('linked_lmp_skus', []);
            if (! is_array($linkedSkus)) {
                $linkedSkus = [];
            }

            $groupSkus = [$sku];
            try {
                $service = new LmpSkuGroupService();
                $service->prepareForSkus(array_values(array_filter(array_map('trim', array_merge([$sku], $linkedSkus)))));
                $resolved = $service->groupContaining($sku);
                if ($resolved !== []) {
                    $groupSkus = $resolved;
                }
            } catch (\Throwable $e) {
                Log::warning('Vinted LMP group lookup failed: ' . $e->getMessage());
            }
            $groupSkus = array_values(array_unique(array_filter(array_map(
                fn ($v) => trim((string) $v),
                array_merge($groupSkus, $linkedSkus, [$sku])
            ))));

            $competitors = collect();
            if (Schema::hasTable('vinted_sku_competitors')) {
                foreach ($groupSkus as $groupSku) {
                    foreach (VintedSkuCompetitor::resolveLookupKeys($groupSku) as $lookupSku) {
                        $found = VintedSkuCompetitor::getCompetitorsForSku($lookupSku, 'vinted');
                        if ($found->isNotEmpty()) {
                            $competitors = $competitors->merge($found);
                        }
                    }
                }
            }
            $competitors = VintedSkuCompetitor::dedupeByItemId($competitors)
                ->filter(fn ($c) => (float) ($c->total_price ?? 0) > 0)
                ->values();
            $lowest = $competitors->first(fn ($c) => empty($c->ignored)) ?: $competitors->first();

            return response()->json([
                'success' => true,
                'sku' => $sku,
                'competitors' => $competitors->map(fn ($c) => [
                    'id' => $c->id,
                    'item_id' => $c->item_id,
                    'price' => (float) ($c->price ?? 0),
                    'shipping_cost' => (float) ($c->shipping_cost ?? 0),
                    'total_price' => (float) ($c->total_price ?? 0),
                    'ignored' => (bool) ($c->ignored ?? false),
                    'link' => $c->product_link,
                    'title' => $c->product_title,
                    'image' => $c->image ?? null,
                    'created_at' => optional($c->created_at)->format('Y-m-d H:i:s'),
                ])->all(),
                'lowest_price' => $lowest ? (float) $lowest->total_price : null,
                'total_count' => $competitors->count(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error fetching Vinted LMP data', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Failed to fetch LMP data: ' . $e->getMessage()], 500);
        }
    }

    public function addLmp(Request $request)
    {
        if (! Schema::hasTable('vinted_sku_competitors')) {
            return response()->json(['error' => 'Vinted LMP table is missing. Run the vinted_sku_competitors migration.'], 503);
        }

        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'item_id' => 'required|string',
                'price' => 'required|numeric|min:0',
                'shipping_cost' => 'nullable|numeric|min:0',
                'product_link' => 'nullable|string',
                'product_title' => 'nullable|string',
                'image' => 'nullable|string',
            ]);

            $sku = trim($validated['sku']);
            $itemId = trim((string) $validated['item_id']);
            $price = (float) $validated['price'];
            $shipping = (float) ($validated['shipping_cost'] ?? 0);
            $total = $price + $shipping;

            if (VintedSkuCompetitor::where('sku', $sku)->where('item_id', $itemId)->exists()) {
                return response()->json(['error' => 'This item is already added as a competitor for this SKU'], 409);
            }

            DB::beginTransaction();
            $lmp = VintedSkuCompetitor::create([
                'sku' => $sku,
                'item_id' => $itemId,
                'price' => $price,
                'shipping_cost' => $shipping,
                'total_price' => $total,
                'marketplace' => 'vinted',
                'product_link' => $validated['product_link'] ?? null,
                'product_title' => $validated['product_title'] ?? null,
                'image' => $validated['image'] ?? null,
            ]);

            $parent = ProductMaster::query()
                ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper($sku)])
                ->value('parent');
            LmpCompetitorHistory::logAction(
                sku: $sku,
                action: 'added',
                itemId: $itemId,
                competitorId: (int) $lmp->id,
                productTitle: $validated['product_title'] ?? null,
                totalPrice: $total,
                parent: $parent ? (string) $parent : null,
                updatedBy: Auth::user()?->name ?? 'N/A',
            );
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Vinted LMP added successfully',
                'data' => [
                    'id' => $lmp->id,
                    'sku' => $lmp->sku,
                    'item_id' => $lmp->item_id,
                    'price' => (float) $lmp->price,
                    'shipping_cost' => (float) $lmp->shipping_cost,
                    'total_price' => (float) $lmp->total_price,
                ],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error adding Vinted LMP', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Failed to add LMP: ' . $e->getMessage()], 500);
        }
    }

    public function deleteLmp(Request $request)
    {
        try {
            $id = $request->input('id');
            if (! $id) {
                return response()->json(['error' => 'LMP ID is required'], 400);
            }
            $lmp = VintedSkuCompetitor::find($id);
            if (! $lmp) {
                return response()->json(['error' => 'LMP entry not found'], 404);
            }

            DB::beginTransaction();
            $itemId = trim((string) $lmp->item_id);
            $toDelete = collect([$lmp]);
            if ($itemId !== '') {
                // The same item linked to other SKUs of this Sku Link LMP group goes with it.
                $candidates = VintedSkuCompetitor::query()->where('item_id', $itemId)->get();
                $filtered = LmpSkuGroupService::filterRowsToSkuGroup($candidates, (string) $lmp->sku);
                $toDelete = $filtered->isNotEmpty() ? $filtered : collect([$lmp]);
            }

            $deletedIds = [];
            foreach ($toDelete as $row) {
                $parent = ProductMaster::query()
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim((string) $row->sku))])
                    ->value('parent');
                LmpCompetitorHistory::logAction(
                    sku: (string) $row->sku,
                    action: 'deleted',
                    itemId: (string) ($row->item_id ?: $itemId),
                    competitorId: (int) $row->id,
                    productTitle: $row->product_title,
                    totalPrice: is_numeric($row->total_price) ? (float) $row->total_price : null,
                    parent: $parent ? (string) $parent : null,
                    updatedBy: Auth::user()?->name ?? 'N/A',
                );
                $deletedIds[] = (int) $row->id;
                $row->delete();
            }
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($deletedIds) > 1
                    ? 'Vinted LMP deleted (' . count($deletedIds) . ' linked rows)'
                    : 'Vinted LMP deleted successfully',
                'deleted_ids' => $deletedIds,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error deleting Vinted LMP', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Failed to delete LMP: ' . $e->getMessage()], 500);
        }
    }
}
