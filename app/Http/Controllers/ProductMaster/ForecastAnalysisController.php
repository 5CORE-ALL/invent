<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Models\SourcingProduct;
use App\Models\ShopifySku;
use App\Models\ForecastAnalysisHistory;
use App\Models\ChannelMasterSummary;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Models\AmazonDataView;
use App\Models\AmazonSkuCompetitor;
use App\Models\JungleScoutProductData;
use App\Models\Supplier;
use App\Models\TransitContainerDetail;
use App\Models\MfrgProgress;
use App\Models\ReadyToShip;
use App\Models\ComparisonData;
use App\Services\SupplierCategorySync;
use App\Services\ToOrderSkuFieldSync;
use App\Services\ToOrderSupplierSync;

class ForecastAnalysisController extends Controller
{
    protected $apiController;

    /** Daily Available % snapshots in channel_master_daily_data (Pacific calendar day). */
    private const AVAILABLE_PCT_CHANNEL = 'forecast_available_pct';

    private const AVAILABLE_PCT_TZ = 'America/Los_Angeles';

    /**
     * Last 12 calendar months through the current Pacific month, oldest first.
     * Advances by one month on the 1st (Pacific).
     *
     * @return list<array{y: int, m: int, name: string, key: string, label: string}>
     */
    private function forecastTrailingMonthWindow(): array
    {
        $now = Carbon::now('America/Los_Angeles')->startOfMonth();
        $window = [];
        for ($i = 11; $i >= 0; $i--) {
            $d = $now->copy()->subMonths($i);
            $window[] = [
                'y' => (int) $d->year,
                'm' => (int) $d->month,
                'name' => $d->format('M'),
                'key' => strtoupper($d->format('M')),
                'label' => strtoupper($d->format('M')).' '.$d->year,
            ];
        }

        return $window;
    }

    /**
     * Public accessor so other pages (To Order Analysis) show the same month window
     * as the /forecast.analysis MSL modal.
     *
     * @return list<array{y: int, m: int, name: string, key: string, label: string}>
     */
    public function getForecastMonthWindow(): array
    {
        return $this->forecastTrailingMonthWindow();
    }

    /** Cache::remember with silent fallback — if cache storage fails, run the query directly. */
    private function cachedOrRun(string $key, int $ttl, callable $cb)
    {
        try {
            return Cache::remember($key, $ttl, $cb);
        } catch (\Throwable $e) {
            return $cb();
        }
    }

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    private function buildForecastAnalysisData(bool $persistDerivedForecastStages = true)
    {
        // ── Ads% calculation identical to getAmazonChannelData() / all-marketplace-master ──
        // 28-day window ending yesterday (Pacific) — same window used by the active-channel page.
        $yesterdayPacific = \Carbon\Carbon::yesterday('America/Los_Angeles');
        $endToday  = $yesterdayPacific->copy()->endOfDay();
        $start28   = $yesterdayPacific->copy()->subDays(27)->startOfDay();

        // Live L30 sales from amazon_orders (non-cancelled)
        $orderHead = DB::table('amazon_orders as o')
            ->where('o.order_date', '>=', $start28)
            ->where('o.order_date', '<=', $endToday)
            ->where(function ($w) {
                $w->whereNull('o.status')->orWhere('o.status', '!=', 'Canceled');
            })
            ->selectRaw('COALESCE(SUM(o.total_amount), 0) as total_sales')
            ->first();
        $liveL30Sales = (float) ($orderHead->total_sales ?? 0);

        // Ad spend from latest marketplace_daily_metrics row for Amazon
        $amazonMetrics = DB::table('marketplace_daily_metrics')
            ->where('channel', 'Amazon')
            ->orderByDesc('date')
            ->first();
        $kwSpent      = (float) ($amazonMetrics?->kw_spent  ?? 0);
        $ptSpent      = (float) ($amazonMetrics?->pmt_spent ?? 0);
        $hlSpent      = (float) ($amazonMetrics?->hl_spent  ?? 0);
        $totalAdSpend = $kwSpent + $ptSpent + $hlSpent;

        // Ads% = same formula as all-marketplace-master
        $defaultChannelAds = $liveL30Sales > 0
            ? round(($totalAdSpend / $liveL30Sales) * 100, 1)
            : null;

        // Improved normalization to handle multiple spaces and hidden whitespace
        $normalizeSku = function ($sku) {
            if (empty($sku)) return '';
            $sku = strtoupper(trim($sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);         // collapse multiple spaces to single space
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);  // remove hidden whitespace characters
            return trim($sku);
        };
        // Canonical SKU form for robust matching across sources (handles spaces, dashes, underscores, etc.)
        $canonicalSku = function ($sku) use ($normalizeSku) {
            $n = $normalizeSku($sku);
            if ($n === '') return '';
            return preg_replace('/[^A-Z0-9]/', '', $n);
        };

        // Load JungleScout once — build parent-grouped data AND sku-level reviews/ratings together
        $jungleScoutRaw = $this->cachedOrRun('fa_jungle_scout', 3600, function () {
            return JungleScoutProductData::query()->get(['parent', 'sku', 'data']);
        });

        $jungleScoutData = $jungleScoutRaw
            ->groupBy(fn($item) => $normalizeSku($item->parent))
            ->map(function ($group) {
                $validPrices = $group->filter(function ($item) {
                    $data = is_array($item->data) ? $item->data : [];
                    $price = $data['price'] ?? null;
                    return is_numeric($price) && $price > 0;
                })->pluck('data.price');

                return [
                    'scout_parent' => $group->first()->parent,
                    'min_price' => $validPrices->isNotEmpty() ? $validPrices->min() : null,
                    'product_count' => $group->count(),
                    'all_data' => $group->map(function ($item) {
                        $data = is_array($item->data) ? $item->data : [];
                        if (isset($data['price'])) {
                            $data['price'] = is_numeric($data['price']) ? (float) $data['price'] : null;
                        }
                        return $data;
                    })->toArray()
                ];
            });

        $jungleReviewsBySku = [];
        $jungleRatingBySku  = [];
        $jungleReviewsBySkuNoSp = [];
        $jungleRatingBySkuNoSp  = [];
        foreach ($jungleScoutRaw as $jsRow) {
            $k = $normalizeSku($jsRow->sku ?? '');
            if ($k === '') continue;
            $kNoSp = str_replace(' ', '', $k);
            $d   = is_array($jsRow->data) ? $jsRow->data : [];
            $rv  = $d['reviews'] ?? null;
            if ($rv !== null && $rv !== '') {
                $v = is_numeric($rv) ? (int) $rv : (string) $rv;
                $jungleReviewsBySku[$k] = $v;
                $jungleReviewsBySkuNoSp[$kNoSp] = $v;
            }
            $rat = $d['rating'] ?? null;
            if ($rat !== null && $rat !== '') {
                $v = is_numeric($rat) ? round((float) $rat, 2) : (string) $rat;
                $jungleRatingBySku[$k] = $v;
                $jungleRatingBySkuNoSp[$kNoSp] = $v;
            }
        }
        unset($jungleScoutRaw); // free memory

        $productListData = DB::table('product_master')
            ->whereNull('deleted_at')
            ->get(['sku', 'parent', 'Values']);

        // Sourcing products are kept out of CP Master (and every other page); Forecast Analysis, and the
        // Purchase Order page built from it, are the only places they appear. A SKU that already exists
        // in CP Master wins, so nothing is listed twice.
        $cpMasterSkuKeys = [];
        foreach ($productListData as $cpRow) {
            $cpKey = SourcingProduct::normalizeSku($cpRow->sku ?? '');
            if ($cpKey !== '') {
                $cpMasterSkuKeys[$cpKey] = true;
            }
        }
        foreach (SourcingProduct::forecastRows($cpMasterSkuKeys) as $sourcingRow) {
            $productListData->push($sourcingRow);
        }

        // Load all shopify data and normalize SKUs for matching
        $shopifyData = $this->cachedOrRun('fa_shopify_skus', 1800, function () {
            return ShopifySku::query()->get(['sku', 'image_src', 'inv', 'quantity', 'price']);
        })->keyBy(function($item) use ($normalizeSku) {
            return $normalizeSku($item->sku);
        });
        // O(1) fallback companion: same data keyed by SKU with all spaces removed.
        $shopifyDataNoSp = [];
        foreach ($shopifyData as $k => $v) {
            $shopifyDataNoSp[str_replace(' ', '', (string) $k)] = $v;
        }

        $amazonPriceBySku = [];
        $amazonPriceBySkuNoSp = [];
        foreach ($this->cachedOrRun('fa_amazon_prices', 1800, function () {
            return DB::table('amazon_datsheets')->whereNotNull('sku')->get(['sku', 'price']);
        }) as $ar) {
            $k = $normalizeSku($ar->sku ?? '');
            if ($k === '') {
                continue;
            }
            $p = is_numeric($ar->price) ? (float) $ar->price : 0.0;
            if ($p > 0) {
                $amazonPriceBySku[$k] = $p;
                $amazonPriceBySkuNoSp[str_replace(' ', '', $k)] = $p;
            }
        }
        $resolveAmazonPrice = function ($sheetSku) use ($amazonPriceBySku, $amazonPriceBySkuNoSp, $normalizeSku) {
            $k = $normalizeSku($sheetSku);
            if (isset($amazonPriceBySku[$k]) && $amazonPriceBySku[$k] > 0) {
                return $amazonPriceBySku[$k];
            }
            $skuNoSpaces = str_replace(' ', '', $k);
            if (isset($amazonPriceBySkuNoSp[$skuNoSpaces]) && $amazonPriceBySkuNoSp[$skuNoSpaces] > 0) {
                return $amazonPriceBySkuNoSp[$skuNoSpaces];
            }
            return 0.0;
        };

        $amazonAdvBySku = [];
        $amazonAdvBySkuNoSp = [];
        foreach ($this->cachedOrRun('fa_amazon_adv', 1800, function () {
            return AmazonDataView::query()->get(['sku', 'value']);
        }) as $advRow) {
            $k = $normalizeSku($advRow->sku ?? '');
            if ($k === '') {
                continue;
            }
            $v = $advRow->value;
            if (! is_array($v)) {
                $v = json_decode($advRow->value ?? '{}', true) ?: [];
            }
            $amazonAdvBySku[$k] = $v;
            $amazonAdvBySkuNoSp[str_replace(' ', '', $k)] = $v;
        }
        $getAmazonAdv = function ($sheetSku) use ($amazonAdvBySku, $amazonAdvBySkuNoSp, $normalizeSku) {
            $k = $normalizeSku($sheetSku);
            if (isset($amazonAdvBySku[$k])) {
                return $amazonAdvBySku[$k];
            }
            $skuNoSpaces = str_replace(' ', '', $k);
            return $amazonAdvBySkuNoSp[$skuNoSpaces] ?? null;
        };

        $getJungleReviews = function ($sheetSku) use ($jungleReviewsBySku, $jungleReviewsBySkuNoSp, $normalizeSku) {
            $k = $normalizeSku($sheetSku);
            if (isset($jungleReviewsBySku[$k])) {
                return $jungleReviewsBySku[$k];
            }
            $skuNoSpaces = str_replace(' ', '', $k);
            return $jungleReviewsBySkuNoSp[$skuNoSpaces] ?? null;
        };
        $getJungleRating = function ($sheetSku) use ($jungleRatingBySku, $jungleRatingBySkuNoSp, $normalizeSku) {
            $k = $normalizeSku($sheetSku);
            if (isset($jungleRatingBySku[$k])) {
                return $jungleRatingBySku[$k];
            }
            $skuNoSpaces = str_replace(' ', '', $k);
            return $jungleRatingBySkuNoSp[$skuNoSpaces] ?? null;
        };

        $supplierRows = Supplier::where('type', 'Supplier')->get(['name', 'parent', 'zone']);
        $supplierMapByParent = [];
        $supplierZoneByName = [];
        foreach ($supplierRows as $row) {
            $zn = trim((string) $row->name);
            if ($zn !== '' && ! isset($supplierZoneByName[$zn])) {
                $supplierZoneByName[$zn] = trim((string) $row->zone);
            }
            $parents = array_map('trim', explode(',', strtoupper($row->parent ?? '')));
            foreach ($parents as $parent) {
                if (!empty($parent)) {
                    $supplierMapByParent[$parent][] = $row->name;
                }
            }
        }

        // Key forecastMap by SKU only for easier matching
        // If multiple records exist for same SKU, prefer the one with non-empty stage value, then non-empty nr value
        $forecastMap = DB::table('forecast_analysis')
            ->get([
                'sku', 'parent', 'approved_qty', 'nr', 'req', 'hide', 'notes',
                'clink', 'olink', 'rfq_form_link', 'rfq_report', 'date_apprvl', 'stage',
            ])
            ->groupBy(function($item) use ($normalizeSku) {
            return $normalizeSku($item->sku);
        })->map(function($group) {
            // Prefer record with non-empty stage value
            $withStage = $group->firstWhere('stage', '!=', null);
            if ($withStage && !empty(trim($withStage->stage))) {
                return $withStage;
            }
            // Otherwise prefer one with non-empty nr
            $withNr = $group->firstWhere('nr', '!=', null);
            if ($withNr && !empty(trim($withNr->nr))) {
                return $withNr;
            }
            return $group->first();
        });
        // Load movement_analysis with only needed columns
        $movementMap = $this->cachedOrRun('fa_movement_analysis', 1800, function () {
            return DB::table('movement_analysis')->get(['sku', 'months']);
        })->keyBy(fn($item) => $normalizeSku($item->sku));

        // Months in the last 12 where Shopify inventory was actually on hand
        // (opening, closing, or a sale). Used as the MSL divisor.
        $invMonthRows = $this->cachedOrRun('fa_inv_available_months:'.Carbon::now('America/Los_Angeles')->format('Y-m'), 1800, function () {
            if (! Schema::hasTable('shopifysku_inventory_history')) {
                return collect();
            }
            $start = Carbon::now('America/Los_Angeles')->subMonths(11)->startOfMonth()->toDateString();

            return DB::table('shopifysku_inventory_history')
                ->selectRaw('sku, YEAR(snapshot_date) as y, MONTH(snapshot_date) as m')
                ->where('snapshot_date', '>=', $start)
                ->where(function ($q) {
                    $q->where('closing_inventory', '>', 0)
                        ->orWhere('opening_inventory', '>', 0)
                        ->orWhere('sold_quantity', '>', 0);
                })
                ->groupByRaw('sku, YEAR(snapshot_date), MONTH(snapshot_date)')
                ->get();
        });
        $invMonthsBySku = [];
        $invMonthsBySkuNoSp = [];
        $invMonthsByCanonical = [];
        foreach ($invMonthRows as $invRow) {
            $invSku = $normalizeSku($invRow->sku ?? '');
            if ($invSku === '') {
                continue;
            }
            $slot = ((int) $invRow->y).'-'.((int) $invRow->m);
            $invMonthsBySku[$invSku][$slot] = true;
            $invMonthsBySkuNoSp[str_replace(' ', '', $invSku)][$slot] = true;
            $invCanon = $canonicalSku($invRow->sku ?? '');
            if ($invCanon !== '') {
                $invMonthsByCanonical[$invCanon][$slot] = true;
            }
        }
        // Trailing 12 months ending this Pacific month. On the 1st the window
        // drops the oldest month and adds the new one (forecast:advance-month).
        $mslWindow = $this->forecastTrailingMonthWindow();
        $mslCurrent = $mslWindow[count($mslWindow) - 1];
        $mslCurrentY = $mslCurrent['y'];
        $mslCurrentM = $mslCurrent['m'];
        $monthCacheKey = sprintf('%04d-%02d', $mslCurrentY, $mslCurrentM);

        // Trailing 12 Shopify months by real year+month.
        // shopify_raw_orders only retains recent months; movement_analysis stores a
        // month name with no year, so a rebuild zeroes older months. Use raw orders
        // (same orders as L30) for months still in the table, and sku_monthly_orders
        // for months that have already aged out of the raw table.
        $shopifyWindowStart = Carbon::create($mslWindow[0]['y'], $mslWindow[0]['m'], 1)->toDateString();
        $rawMinMonth = $this->cachedOrRun('fa_shopify_raw_min_month:'.$monthCacheKey, 1800, function () {
            if (! Schema::hasTable('shopify_raw_orders')) {
                return null;
            }
            $min = DB::table('shopify_raw_orders')->min('order_date');

            return $min ? Carbon::parse($min)->startOfMonth()->toDateString() : null;
        });
        $rawMonthRows = $this->cachedOrRun('fa_shopify_raw_months:'.$monthCacheKey, 1800, function () use ($shopifyWindowStart) {
            if (! Schema::hasTable('shopify_raw_orders')) {
                return collect();
            }

            return DB::table('shopify_raw_orders')
                ->selectRaw('sku, YEAR(order_date) as y, MONTH(order_date) as m, SUM(quantity) as qty')
                ->where('order_date', '>=', $shopifyWindowStart)
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->groupByRaw('sku, YEAR(order_date), MONTH(order_date)')
                ->get();
        });
        $histMonthRows = $this->cachedOrRun('fa_sku_monthly_orders:'.$monthCacheKey, 1800, function () use ($shopifyWindowStart) {
            if (! Schema::hasTable('sku_monthly_orders')) {
                return collect();
            }

            return DB::table('sku_monthly_orders')
                ->whereRaw("STR_TO_DATE(CONCAT(year,'-',month,'-01'), '%Y-%c-%d') >= ?", [$shopifyWindowStart])
                ->get(['sku', 'year', 'month', 'order_count']);
        });
        $indexMonthQty = function ($rows, string $qtyField) use ($normalizeSku, $canonicalSku) {
            $bySku = [];
            $byNoSp = [];
            $byCanon = [];
            foreach ($rows as $row) {
                $skuKey = $normalizeSku($row->sku ?? '');
                if ($skuKey === '') {
                    continue;
                }
                $slot = ((int) ($row->y ?? $row->year)).'-'.((int) ($row->m ?? $row->month));
                $qty = (int) ($row->{$qtyField} ?? 0);
                $bySku[$skuKey][$slot] = ($bySku[$skuKey][$slot] ?? 0) + $qty;
                $byNoSp[str_replace(' ', '', $skuKey)][$slot] = ($byNoSp[str_replace(' ', '', $skuKey)][$slot] ?? 0) + $qty;
                $canon = $canonicalSku($row->sku ?? '');
                if ($canon !== '') {
                    $byCanon[$canon][$slot] = ($byCanon[$canon][$slot] ?? 0) + $qty;
                }
            }

            return [$bySku, $byNoSp, $byCanon];
        };
        [$rawMonthsBySku, $rawMonthsBySkuNoSp, $rawMonthsByCanonical] = $indexMonthQty($rawMonthRows, 'qty');
        [$histMonthsBySku, $histMonthsBySkuNoSp, $histMonthsByCanonical] = $indexMonthQty($histMonthRows, 'order_count');
        $lookupMonthQty = function (array $bySku, array $byNoSp, array $byCanon, string $sku, string $slot) use ($normalizeSku, $canonicalSku) {
            $skuKey = $normalizeSku($sku);
            if (isset($bySku[$skuKey][$slot])) {
                return (int) $bySku[$skuKey][$slot];
            }
            $noSp = str_replace(' ', '', $skuKey);
            if (isset($byNoSp[$noSp][$slot])) {
                return (int) $byNoSp[$noSp][$slot];
            }
            $canon = $canonicalSku($sku);
            if ($canon !== '' && isset($byCanon[$canon][$slot])) {
                return (int) $byCanon[$canon][$slot];
            }

            return null;
        };

        // Lifetime MSL: everything older than the trailing-12-month window.
        // Sales come from sku_monthly_orders (closed months), stock-on-hand months from
        // shopifysku_inventory_history. Both are limited to whatever history exists.
        // MSL looks at the last 2 YEARS only: the 12-month window plus the 12 months before it.
        $mslTwoYearStart = Carbon::create($mslWindow[0]['y'], $mslWindow[0]['m'], 1)->subMonths(12)->toDateString();
        $olderHistRows = $this->cachedOrRun('fa_sku_monthly_orders_older_2y:'.$monthCacheKey, 1800, function () use ($shopifyWindowStart, $mslTwoYearStart) {
            if (! Schema::hasTable('sku_monthly_orders')) {
                return collect();
            }

            return DB::table('sku_monthly_orders')
                ->whereRaw("STR_TO_DATE(CONCAT(year,'-',month,'-01'), '%Y-%c-%d') < ?", [$shopifyWindowStart])
                ->whereRaw("STR_TO_DATE(CONCAT(year,'-',month,'-01'), '%Y-%c-%d') >= ?", [$mslTwoYearStart])
                ->get(['sku', 'year', 'month', 'order_count']);
        });
        $olderInvRows = $this->cachedOrRun('fa_inv_available_months_older:'.$monthCacheKey, 1800, function () use ($shopifyWindowStart) {
            if (! Schema::hasTable('shopifysku_inventory_history')) {
                return collect();
            }

            return DB::table('shopifysku_inventory_history')
                ->selectRaw('sku, YEAR(snapshot_date) as y, MONTH(snapshot_date) as m')
                ->where('snapshot_date', '<', $shopifyWindowStart)
                ->where(function ($q) {
                    $q->where('closing_inventory', '>', 0)
                        ->orWhere('opening_inventory', '>', 0)
                        ->orWhere('sold_quantity', '>', 0);
                })
                ->groupByRaw('sku, YEAR(snapshot_date), MONTH(snapshot_date)')
                ->get();
        });
        [$olderQtyBySku, $olderQtyByNoSp, $olderQtyByCanon] = $indexMonthQty($olderHistRows, 'order_count');
        // Inventory rows carry no qty; the index is only used for which months had stock.
        [$olderInvBySku, $olderInvByNoSp, $olderInvByCanon] = $indexMonthQty($olderInvRows, 'qty');
        $lookupOlderSlots = function (array $bySku, array $byNoSp, array $byCanon, string $sku) use ($normalizeSku, $canonicalSku): array {
            $skuKey = $normalizeSku($sku);
            if (isset($bySku[$skuKey])) {
                return $bySku[$skuKey];
            }
            $noSp = str_replace(' ', '', $skuKey);
            if (isset($byNoSp[$noSp])) {
                return $byNoSp[$noSp];
            }
            $canon = $canonicalSku($sku);
            if ($canon !== '' && isset($byCanon[$canon])) {
                return $byCanon[$canon];
            }

            return [];
        };
        $readyToShipRows = DB::table('ready_to_ship')
            ->where('transit_inv_status', 0)
            ->whereNull('deleted_at')
            ->get([
                'sku', 'parent', 'qty', 'rec_qty', 'rate', 'payment', 'pay_term',
                'packing_list', 'photo_mail_send', 'area',
            ]);
        $mergeReadyToShipRows = function($rows) {
            $preferred = $rows->first(function($r) {
                return trim((string)($r->pay_term ?? '')) !== '';
            }) ?? $rows->first();
            $pick = function($field) use ($rows, $preferred) {
                foreach ($rows as $r) {
                    $v = $r->{$field} ?? null;
                    if ($v !== null && trim((string)$v) !== '') return $v;
                }
                return $preferred->{$field} ?? null;
            };
            return (object)[
                'sku' => $preferred->sku ?? '',
                'qty' => (float) $rows->sum(fn ($r) => (float) ($r->qty ?? 0)),
                'rec_qty' => $pick('rec_qty'),
                'rate' => (float)($pick('rate') ?? 0),
                'payment' => $pick('payment') ?? 'No',
                'pay_term' => $pick('pay_term') ?? '',
                'packing_list' => $pick('packing_list') ?? 'No',
                'photo_mail_send' => $pick('photo_mail_send') ?? 'No',
                'area' => $pick('area') ?? '',
            ];
        };
        $readyToShipMap = $readyToShipRows
            ->groupBy(fn($item) => $normalizeSku($item->sku))
            ->map($mergeReadyToShipRows);
        $readyToShipMapCanonical = $readyToShipRows
            ->groupBy(fn($item) => $canonicalSku($item->sku))
            ->map($mergeReadyToShipRows);
        $getReadyToShipForSku = function($sku) use ($readyToShipMap, $readyToShipMapCanonical, $normalizeSku, $canonicalSku) {
            $k = $normalizeSku($sku);
            if ($k !== '' && $readyToShipMap->has($k)) return $readyToShipMap->get($k);
            $c = $canonicalSku($sku);
            if ($c !== '' && $readyToShipMapCanonical->has($c)) return $readyToShipMapCanonical->get($c);
            return null;
        };
        // Single query for to_order_analysis covering all needed columns.
        // `exec` is included so the forecast.analysis grid can expose an editable
        // Exec column that reads/writes the same source-of-truth used by /update-link
        // and the MFRG In Progress page.
        $toOrderRows = DB::table('to_order_analysis')
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['id', 'sku', 'parent', 'approved_qty', 'updated_at', 'supplier_name',
                   'rfq_form_link', 'rfq_report_link', 'sheet_link', 'exec']);
        $toOrderApprovedBySkuParent = collect($toOrderRows)
            ->groupBy(function ($r) use ($normalizeSku) {
                return $normalizeSku($r->sku) . '|' . $normalizeSku($r->parent ?? '');
            })
            ->map(function ($rows) {
                $latest = $rows->first();
                return (float) ($latest->approved_qty ?? 0);
            });
        $toOrderApprovedBySku = collect($toOrderRows)
            ->groupBy(fn ($r) => $normalizeSku($r->sku))
            ->map(function ($rows) {
                $latest = $rows->first();
                return (float) ($latest->approved_qty ?? 0);
            });
        $toOrderMetaBySku = collect($toOrderRows)
            ->groupBy(fn($r) => $normalizeSku($r->sku))
            ->map(function($rows) {
                $pick = function($field) use ($rows) {
                    foreach ($rows as $r) {
                        $v = trim((string)($r->{$field} ?? ''));
                        if ($v !== '') return $v;
                    }
                    return '';
                };
                // Latest row with an explicit supplier_name (newest first); matches exec pick logic.
                $supplierName = null;
                foreach ($rows as $r) {
                    if ($r->supplier_name !== null) {
                        $supplierName = $r->supplier_name;
                        break;
                    }
                }
                // Exec: prefer the first non-empty value across all rows for this SKU
                // so a freshly-written exec on one variant doesn't get hidden by an
                // older row that happens to come back first from the DB.
                $exec = $pick('exec');

                return (object)[
                    'rfq_form_link'  => $pick('rfq_form_link'),
                    'rfq_report_link'=> $pick('rfq_report_link'),
                    'sheet_link'     => $pick('sheet_link'),
                    'supplier_name'  => $supplierName,
                    'exec'           => $exec,
                ];
            });
        $mfrg = DB::table('mfrg_progress')
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get([
                'sku', 'parent', 'supplier', 'ready_to_ship', 'qty', 'rate',
                'pkg_inst', 'u_manual', 'compliance', 'created_at',
            ])
            ->groupBy(fn ($item) => $normalizeSku($item->sku))
            ->map(function ($rows) {
                // A SKU can have several live mfrg_progress rows. Prefer the real MIP row
                // (ready_to_ship No/empty AND qty > 0) over a newer blank placeholder row
                // (qty NULL, e.g. created by a supplier sync); otherwise the placeholder
                // hides the MIP qty and the SKU falls back to the "Order" stage.
                $activeMip = $rows->first(function ($r) {
                    $rts = trim((string) ($r->ready_to_ship ?? ''));
                    return ($rts === '' || $rts === 'No') && (float) ($r->qty ?? 0) > 0;
                });

                return $activeMip ?? $rows->first();
            });

        // LMP (Lowest Market Price) lookups — same source the /amazon-tabulator-view page
        // uses, so the LMP column on /forecast.analysis stays in lock-step with Amazon
        // pricing master data. Built ONCE before the per-row loop; per-item attach is O(1).
        // `details` = collection of all competitors per SKU (sorted by price ascending);
        // `lowest` = the cheapest competitor object per SKU.
        try {
            $lmpLookups = AmazonSkuCompetitor::buildGroupedLookup('amazon');
            $lmpDetailsLookup = $lmpLookups['details'] ?? collect();
            $lmpLowestLookup  = $lmpLookups['lowest']  ?? collect();
        } catch (\Throwable $e) {
            Log::warning('LMP lookup failed on /forecast.analysis: ' . $e->getMessage());
            $lmpDetailsLookup = collect();
            $lmpLowestLookup  = collect();
        }
        $purchases = DB::table('purchases')->whereNull('deleted_at')
            ->select('items')
            ->get()
            ->flatMap(function ($row) {
                $items = json_decode($row->items);

                if (!is_array($items)) return [];
                
                return collect($items)->mapWithKeys(function ($item) {
                    if (!isset($item->sku)) return [];
                    return [$item->sku => $item];
                });
            });

        // Normalize container labels to stable codes (e.g. "Container 86", "C-86" -> "C-86")
        $normalizeContainerCode = function ($name) {
            $raw = strtoupper(trim((string)($name ?? '')));
            if ($raw === '') return '';
            if (preg_match('/(\d+)/', $raw, $m)) {
                return 'C-' . $m[1];
            }
            $raw = preg_replace('/\s+/u', ' ', $raw);
            return trim($raw);
        };

        // Get container records that have been successfully pushed to warehouse
        $warehousePushedRecords = DB::table('inventory_warehouse')
            ->where('push_status', 'success')
            ->select('our_sku', 'tab_name')
            ->get()
            ->map(function($record) use ($normalizeSku, $normalizeContainerCode, $canonicalSku) {
                return [
                    'sku' => $normalizeSku($record->our_sku ?? ''),
                    'sku_canonical' => $canonicalSku($record->our_sku ?? ''),
                    'container' => $normalizeContainerCode($record->tab_name ?? ''),
                ];
            })
            ->toArray();

        $transitContainer = TransitContainerDetail::whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')
                ->orWhere('status', '');
            })
            ->select('our_sku', 'tab_name', 'no_of_units', 'total_ctn', 'rate')
            ->get()
            ->filter(function ($item) use ($warehousePushedRecords, $normalizeSku, $normalizeContainerCode, $canonicalSku) {
                // Only exclude specific container records that have been pushed to warehouse
                $normalizedSku = $normalizeSku($item->our_sku ?? '');
                $canonicalItemSku = $canonicalSku($item->our_sku ?? '');
                $containerCode = $normalizeContainerCode($item->tab_name ?? '');
                
                // Check if this specific SKU + Container combination has been pushed to warehouse
                foreach ($warehousePushedRecords as $pushedRecord) {
                    $skuMatches = (
                        ($pushedRecord['sku'] !== '' && $pushedRecord['sku'] === $normalizedSku) ||
                        ($pushedRecord['sku_canonical'] !== '' && $pushedRecord['sku_canonical'] === $canonicalItemSku)
                    );
                    if ($skuMatches &&
                        $pushedRecord['container'] !== '' &&
                        $containerCode !== '' &&
                        $pushedRecord['container'] === $containerCode) {
                        return false; // Exclude this specific container record
                    }
                }
                return true; // Keep this record
            })
            ->groupBy(fn($item) => $normalizeSku($item->our_sku ?? ''))
            ->map(function ($group) {
                $transitSum = 0;
                $transitValueSum = 0; // Sum of (qty * rate) for each row (like transit-container-details page)
                $rate = 0;
                foreach ($group as $row) {
                    $no_of_units = (float) ($row->no_of_units ?? 0);
                    $total_ctn = (float) ($row->total_ctn ?? 0);
                    $rowRate = (float) ($row->rate ?? 0);
                    $qty = $no_of_units * $total_ctn;
                    $transitSum += $qty;
                    // Calculate value as qty * rate for each row (like transit-container-details page: amount = qty * rate)
                    if ($qty > 0 && $rowRate > 0) {
                        $transitValueSum += ($qty * $rowRate);
                    }
                    if (!empty($row->rate)) {
                        $rate = $rowRate; // Keep last rate (for backward compatibility)
                    }
                }

                return (object)[
                    'tab_name' => $group->pluck('tab_name')->unique()->implode(', '),
                    'transit' => $transitSum,
                    'rate' => $rate,
                    'transit_value' => $transitValueSum, // Total value as sum of (qty * rate) for all rows
                ];
            })
            ->keyBy(fn($item, $key) => $key);

        // Fallback map keyed by canonical SKU to absorb formatting differences between data sources.
        $transitContainerByCanonical = collect($transitContainer)
            ->groupBy(function ($item, $skuKey) use ($canonicalSku) {
                return $canonicalSku($skuKey);
            })
            ->map(function ($group) {
                $transitSum = 0.0;
                $transitValueSum = 0.0;
                $rate = 0.0;
                $tabNames = [];
                foreach ($group as $row) {
                    $transitSum += (float)($row->transit ?? 0);
                    $transitValueSum += (float)($row->transit_value ?? 0);
                    if ((float)($row->rate ?? 0) > 0) {
                        $rate = (float)$row->rate;
                    }
                    $parts = array_filter(array_map('trim', explode(',', (string)($row->tab_name ?? ''))));
                    foreach ($parts as $p) $tabNames[$p] = true;
                }
                return (object)[
                    'tab_name' => implode(', ', array_keys($tabNames)),
                    'transit' => $transitSum,
                    'rate' => $rate,
                    'transit_value' => $transitValueSum,
                ];
            });
        $getTransitContainerForSku = function ($sku) use ($transitContainer, $transitContainerByCanonical, $normalizeSku, $canonicalSku) {
            $n = $normalizeSku($sku);
            if ($n !== '' && isset($transitContainer[$n])) {
                return $transitContainer[$n];
            }
            $c = $canonicalSku($sku);
            if ($c !== '' && $transitContainerByCanonical->has($c)) {
                return $transitContainerByCanonical->get($c);
            }
            return (object)[
                'tab_name' => '',
                'transit' => 0,
                'rate' => 0,
                'transit_value' => 0,
            ];
        };



        // ROOT-CAUSE FIX (stages / missing SKUs): this grid is built by walking product_master, so a SKU that has
        // real quantity in the pipeline (MIP, Ready-to-Ship or Transit) but is missing/archived in product_master
        // used to vanish from Forecast while MIP / R2S still listed it, and the pages disagreed. Any SKU with
        // pipeline quantity is added as a row here, so Forecast, MIP and R2S always show the same items.
        $pmKnown = [];
        foreach ($productListData as $p) {
            $pk = $normalizeSku($p->sku ?? '');
            if ($pk !== '') {
                $pmKnown[$pk] = true;
            }
        }
        $orphans = []; // normalizedSku => parent
        $addOrphan = function ($sku, $parent) use (&$orphans, $pmKnown, $normalizeSku) {
            $k = $normalizeSku($sku);
            if ($k === '' || isset($pmKnown[$k])) {
                return;
            }
            if (! isset($orphans[$k]) || ($orphans[$k] === '' && trim((string) $parent) !== '')) {
                $orphans[$k] = $normalizeSku($parent ?? '');
            }
        };
        foreach ($mfrg as $r) {
            $rts = $r->ready_to_ship ?? 'No';
            if (($rts === 'No' || $rts === '' || $rts === null) && (float) ($r->qty ?? 0) > 0) {
                $addOrphan($r->sku, $r->parent ?? '');
            }
        }
        foreach ($readyToShipRows as $r) {
            if ((float) ($r->qty ?? 0) > 0) {
                $addOrphan($r->sku, $r->parent ?? '');
            }
        }
        $transitParentBySku = [];
        foreach ($transitContainer as $tk => $t) {
            if ((float) ($t->transit ?? 0) > 0 && ! isset($pmKnown[$tk])) {
                if ($transitParentBySku === []) {
                    foreach (DB::table('transit_container_details')->whereNull('deleted_at')->get(['our_sku', 'parent']) as $tr) {
                        $kk = $normalizeSku($tr->our_sku ?? '');
                        if ($kk !== '' && trim((string) ($tr->parent ?? '')) !== '') {
                            $transitParentBySku[$kk] = $tr->parent;
                        }
                    }
                    $transitParentBySku['__loaded__'] = '';
                }
                $addOrphan($tk, $transitParentBySku[$tk] ?? '');
            }
        }
        foreach ($orphans as $k => $parent) {
            $productListData->push((object) ['sku' => $k, 'parent' => $parent, 'Values' => null]);
        }

        $processedData = [];
        $stagePendingUpdates = []; // [normalizedSku => derivedStage] — flushed after loop

        $categoryBySku = SupplierCategorySync::resolveCategoryMapForSkus(
            collect($productListData)->map(fn ($p) => $normalizeSku($p->sku ?? ''))->filter()->unique()->values()->all()
        );

        // Avg NPFT% / Avg NROI% from /pricing-master-cvr (latest SKU snapshot; parent blue row = avg of children)
        $cvrNpftNroiBySku = [];
        $cvrNpftNroiBySkuNoSp = [];
        if (
            Schema::hasTable('pricing_master_daily_snapshots_sku')
            && Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_pft')
            && Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_nroi')
        ) {
            try {
                $latestCvrSnapDate = DB::table('pricing_master_daily_snapshots_sku')->max('snapshot_date');
                if ($latestCvrSnapDate) {
                    $cvrSnapRows = DB::table('pricing_master_daily_snapshots_sku')
                        ->where('snapshot_date', $latestCvrSnapDate)
                        ->select(['sku', 'avg_pft', 'avg_nroi'])
                        ->get();
                    foreach ($cvrSnapRows as $snapRow) {
                        $k = $normalizeSku($snapRow->sku ?? '');
                        if ($k === '') {
                            continue;
                        }
                        $entry = [
                            'npft' => isset($snapRow->avg_pft) && $snapRow->avg_pft !== null
                                ? (int) round((float) $snapRow->avg_pft) : null,
                            'nroi' => isset($snapRow->avg_nroi) && $snapRow->avg_nroi !== null
                                ? (int) round((float) $snapRow->avg_nroi) : null,
                        ];
                        $cvrNpftNroiBySku[$k] = $entry;
                        $cvrNpftNroiBySkuNoSp[str_replace(' ', '', $k)] = $entry;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Forecast: failed to load pricing-master-cvr NPFT/NROI snapshot: '.$e->getMessage());
            }
        }

        // SKUs that already have Comparison Data (CD) sheet cells saved.
        $cdAvailableBySku = [];
        try {
            if (Schema::hasTable('comparison_data')) {
                foreach (ComparisonData::query()->get(['sku', 'sheet_data']) as $cdRow) {
                    $cdSku = $normalizeSku($cdRow->sku ?? '');
                    if ($cdSku === '') {
                        continue;
                    }
                    $cells = is_array($cdRow->sheet_data) ? ($cdRow->sheet_data['cells'] ?? []) : [];
                    if (is_array($cells) && $cells !== []) {
                        $cdAvailableBySku[$cdSku] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Forecast: failed to load comparison_data availability: '.$e->getMessage());
        }

        // Returned qty per SKU over the last 12 months (refund_records, same window as the
        // sales basis used for MSL). Return Rate = returned qty ÷ units sold (msl_basis_qty).
        $returnQtyBySku = [];
        try {
            if (Schema::hasTable('refund_records')) {
                $returnRows = DB::table('refund_records')
                    ->where('created_at', '>=', Carbon::now()->subMonths(12))
                    ->groupBy('sku')
                    ->selectRaw('sku, SUM(qty) as total_qty')
                    ->get();
                foreach ($returnRows as $returnRow) {
                    $returnSku = $normalizeSku($returnRow->sku ?? '');
                    if ($returnSku === '') {
                        continue;
                    }
                    $returnQtyBySku[$returnSku] = ($returnQtyBySku[$returnSku] ?? 0) + (int) $returnRow->total_qty;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Forecast: failed to load refund_records return qty: '.$e->getMessage());
        }

        foreach ($productListData as $prodData) {
            $sheetSku = $normalizeSku($prodData->sku);
            if (empty($sheetSku)) continue;
            $toOrderMeta = $toOrderMetaBySku->get($sheetSku);

            $item = new \stdClass();
            $item->SKU = $sheetSku;
            $item->has_cd = !empty($cdAvailableBySku[$sheetSku]);
            $item->Parent = $normalizeSku($prodData->parent ?? '');
            $item->is_sourcing = ! empty($prodData->is_sourcing);
            $toOrderKey = $sheetSku . '|' . $item->Parent;
            $item->two_order_qty = (float) (
                $toOrderApprovedBySkuParent->get(
                    $toOrderKey,
                    (float) $toOrderApprovedBySku->get($sheetSku, 0)
                )
            );
            $item->is_parent = stripos($sheetSku, 'PARENT') !== false;
            $parentSupplierTag = isset($supplierMapByParent[$item->Parent])
                ? implode(', ', array_unique($supplierMapByParent[$item->Parent]))
                : '';
            // One SKU-level source: to_order_analysis.supplier_name when set (incl. empty string); else parent-linked suppliers
            $item->{'Supplier Tag'} = ($toOrderMeta !== null && $toOrderMeta->supplier_name !== null)
                ? (string) $toOrderMeta->supplier_name
                : $parentSupplierTag;
            // Exec column data: from to_order_analysis.exec (same source as MFRG In
            // Progress page and the /update-link Exec save path).
            $item->exec = $toOrderMeta !== null ? (string) ($toOrderMeta->exec ?? '') : '';

            $valuesRaw = $prodData->Values ?? '{}';
            $values = json_decode($valuesRaw, true);
            $productMasterMoq = (isset($values['moq']) && $values['moq'] !== '' && is_numeric($values['moq']))
                ? (float) $values['moq']
                : 0.0;

            $item->{'CP'} = $values['cp'] ?? '';
            $item->{'LP'} = $values['lp'] ?? '';
            $item->{'MOQ'} = $values['moq'] ?? '';
            $item->{'SH'} = $values['ship'] ?? '';
            $item->{'Freight'} = $values['frght'] ?? '';
            $item->{'CBM MSL'} = $values['cbm'] ?? '';
            $item->{'GW (LB)'} = $values['wt_act'] ?? '';
            $item->{'GW (KG)'} = is_numeric($values['wt_act'] ?? null) ? round($values['wt_act'] * 0.45, 2) : '';

            $shopify = $shopifyData[$sheetSku] ?? null;

            // If exact match fails, fall back to the spaces-stripped index (O(1)).
            if (!$shopify && !empty($sheetSku)) {
                $shopify = $shopifyDataNoSp[str_replace(' ', '', $sheetSku)] ?? null;
            }
            
            $imageFromShopify = $shopify ? ($shopify->image_src ?? null) : null;
            $imageFromProductMaster = $values['image_path'] ?? null;
            $item->Image = $imageFromShopify ?: $imageFromProductMaster;

            // Safely get inventory - check if shopify exists first
            $item->INV = ($shopify && isset($shopify->inv)) ? (int)$shopify->inv : 0;
            $item->L30 = ($shopify && isset($shopify->quantity)) ? (int)$shopify->quantity : 0;
            
            // Calculate shopifyb2c_price and inv_value
            $shopifyb2c_price = ($shopify && isset($shopify->price)) ? (float)$shopify->price : 0;
            $item->shopifyb2c_price = $shopifyb2c_price;
            $item->inv_value = $item->INV * $shopifyb2c_price;
            
            // Calculate lp_value (LP * INV)
            $lp = is_numeric($item->{'LP'}) ? (float)$item->{'LP'} : 0;
            $item->lp_value = $lp * $item->INV;

            $adv = $getAmazonAdv($sheetSku);
            $item->avg_gpft_pct = null;
            $item->avg_groi_pct = null; // legacy field
            $item->avg_ad_pct   = $defaultChannelAds;   // channel-level Ads% (same as /all-marketplace-master Amazon)
            // NPFT / NROI columns: same Avg NPFT% / Avg NROI% as /pricing-master-cvr (incl. parent blue-row avg)
            $cvrMetrics = $cvrNpftNroiBySku[$sheetSku]
                ?? $cvrNpftNroiBySkuNoSp[str_replace(' ', '', $sheetSku)]
                ?? null;
            $item->avg_npft_pct = is_array($cvrMetrics) ? ($cvrMetrics['npft'] ?? null) : null;
            $item->avg_nroi_pct = is_array($cvrMetrics) ? ($cvrMetrics['nroi'] ?? null) : null;

            // STD PFT% / STD NROI%: margin at the Amazon Std Price (amazon_data_view.STANDARD_PRICE).
            //   gross    = Std × 0.70 − Ship − LP − 10% promo (10% of Std)
            //   STD PFT  = gross ÷ Std × 100
            //   STD NROI = gross ÷ LP  × 100
            $stdPrice = is_array($adv) && is_numeric($adv['STANDARD_PRICE'] ?? null) ? (float) $adv['STANDARD_PRICE'] : 0.0;
            $shipCost = is_numeric($values['ship'] ?? null) ? (float) $values['ship'] : 0.0;
            $item->std_price = $stdPrice > 0 ? round($stdPrice, 2) : null;
            $item->std_pft_pct = null;
            $item->std_nroi_pct = null;
            if ($stdPrice > 0) {
                $gross = ($stdPrice * 0.70) - $shipCost - $lp - ($stdPrice * 0.10);
                $item->std_pft_pct = round(($gross / $stdPrice) * 100, 2);
                $item->std_nroi_pct = $lp > 0 ? round(($gross / $lp) * 100, 2) : null;
            }
            if (is_array($adv)) {
                $gpft = (float) ($adv['GPFT'] ?? 0);
                $roiPct = (float) ($adv['ROI'] ?? 0);
                $hasAdv = array_key_exists('GPFT', $adv) || array_key_exists('ROI', $adv);
                if ($hasAdv || $gpft != 0.0 || $roiPct != 0.0) {
                    $item->avg_gpft_pct = (int) round($gpft);
                    $item->avg_groi_pct = (int) round($roiPct);
                }
            }
            $item->reviews = $getJungleReviews($sheetSku);
            $item->rating = $getJungleRating($sheetSku);

            // if (!empty($item->Parent) && $jungleScoutData->has($item->Parent)) {
            //     $item->scout_data = json_decode(json_encode($jungleScoutData[$item->Parent]), true);
            // }

            // Initialize nr field to empty string first
            $item->nr = '';
            
            // Match forecast record by SKU only
            if ($forecastMap->has($sheetSku)) {
                $forecast = $forecastMap->get($sheetSku);
                $item->{'Approved QTY'} = $forecast->approved_qty ?? 0;
                // MOQ on forecast = same as two-orders (approved_qty) so changes on to-order page show here
                $approved = $forecast->approved_qty ?? null;
                $item->{'MOQ'} = ($approved !== null && $approved !== '') ? $approved : ($item->{'MOQ'} ?? '');
                
                // Get and normalize nr value - preserve the value even if it's empty
                $nrValue = $forecast->nr ?? null;
                if ($nrValue !== null && $nrValue !== '') {
                    $item->nr = strtoupper(trim((string)$nrValue));
                    // Ensure it's a valid value
                    if (!in_array($item->nr, ['REQ', 'NR', 'LATER'])) {
                        $item->nr = 'REQ'; // Default to REQ if invalid
                    }
                } else {
                    $item->nr = ''; // Keep as empty string, formatter will default to REQ
                }
                
                $item->req = $forecast->req ?? '';
                $item->hide = $forecast->hide ?? '';
                $item->notes = $forecast->notes ?? '';
                $item->{'Clink'} = $forecast->clink ?? '';
                $item->{'Olink'} = $forecast->olink ?? '';
                $item->rfq_form_link = trim((string)($forecast->rfq_form_link ?? '')) ?: trim((string)($toOrderMeta->rfq_form_link ?? ''));
                $item->rfq_report = trim((string)($forecast->rfq_report ?? '')) ?: trim((string)($toOrderMeta->rfq_report_link ?? ''));
                $item->sheet_link = trim((string)($toOrderMeta->sheet_link ?? ''));
                $item->date_apprvl = $forecast->date_apprvl ?? '';
                // Normalize stage value: trim and convert to lowercase
                $stageValue = $forecast->stage ?? '';
                $item->stage = !empty($stageValue) ? strtolower(trim($stageValue)) : '';
            } else {
                // If key not found in map, try direct database lookup by SKU only
                $forecastRecord = DB::table('forecast_analysis')
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim($sheetSku))])
                    ->orderByRaw("CASE WHEN stage IS NOT NULL AND stage != '' THEN 0 ELSE 1 END")
                    ->orderByRaw("CASE WHEN nr IS NOT NULL AND nr != '' THEN 0 ELSE 1 END")
                    ->first();
                
                if ($forecastRecord) {
                    $item->{'Approved QTY'} = $forecastRecord->approved_qty ?? 0;
                    // MOQ = same as two-orders (approved_qty)
                    $approved = $forecastRecord->approved_qty ?? null;
                    $item->{'MOQ'} = ($approved !== null && $approved !== '') ? $approved : ($item->{'MOQ'} ?? '');
                    
                    // Get and normalize nr value
                    $nrValue = $forecastRecord->nr ?? null;
                    if ($nrValue !== null && $nrValue !== '') {
                        $item->nr = strtoupper(trim((string)$nrValue));
                        // Ensure it's a valid value
                        if (!in_array($item->nr, ['REQ', 'NR', 'LATER'])) {
                            $item->nr = 'REQ'; // Default to REQ if invalid
                        }
                    } else {
                        $item->nr = ''; // Keep as empty string, formatter will default to REQ
                    }
                    
                    $item->req = $forecastRecord->req ?? '';
                    $item->hide = $forecastRecord->hide ?? '';
                    $item->notes = $forecastRecord->notes ?? '';
                    $item->{'Clink'} = $forecastRecord->clink ?? '';
                    $item->{'Olink'} = $forecastRecord->olink ?? '';
                    $item->rfq_form_link = trim((string)($forecastRecord->rfq_form_link ?? '')) ?: trim((string)($toOrderMeta->rfq_form_link ?? ''));
                    $item->rfq_report = trim((string)($forecastRecord->rfq_report ?? '')) ?: trim((string)($toOrderMeta->rfq_report_link ?? ''));
                    $item->sheet_link = trim((string)($toOrderMeta->sheet_link ?? ''));
                    $item->date_apprvl = $forecastRecord->date_apprvl ?? '';
                    // Normalize stage value: trim and convert to lowercase
                    $stageValue = $forecastRecord->stage ?? '';
                    $item->stage = !empty($stageValue) ? strtolower(trim($stageValue)) : '';
                }
            }
            if (!isset($item->rfq_form_link)) $item->rfq_form_link = trim((string)($toOrderMeta->rfq_form_link ?? ''));
            if (!isset($item->rfq_report)) $item->rfq_report = trim((string)($toOrderMeta->rfq_report_link ?? ''));
            if (!isset($item->sheet_link)) $item->sheet_link = trim((string)($toOrderMeta->sheet_link ?? ''));

            $transitForSku = $getTransitContainerForSku($prodData->sku ?? '');
            $item->containerName = $transitForSku->tab_name ?? '';
            $item->transit = $transitForSku->transit ?? 0;
            $item->transit_rate = (float)($transitForSku->rate ?? 0);
            $item->transit_value_calculated = (float)($transitForSku->transit_value ?? 0); // Pre-calculated value from transit_container_details


            $readyToShipQty = 0;
            $r2sRate = 0;
            $r2sHasRecord = false;
            $r2sOrderQty = 0;
            $r2sRecQty = 0;
            $r2sPayment = 'No';
            $r2sPayTerm = '';
            $r2sPackingList = 'No';
            $r2sNewPhoto = 'No';
            $r2sZone = '';
            $readyToShipData = $getReadyToShipForSku($sheetSku);
            if($readyToShipData){
                $r2sHasRecord = true;
                $readyToShipQty = $readyToShipData->qty ?? 0;
                $r2sRate = (float) ($readyToShipData->rate ?? 0);
                $r2sOrderQty = (float) ($readyToShipData->qty ?? 0);
                $r2sRecQty = ($readyToShipData->rec_qty !== null && $readyToShipData->rec_qty !== '')
                    ? (float) $readyToShipData->rec_qty
                    : (float) $r2sOrderQty;
                $r2sPayment = $readyToShipData->payment ?? 'No';
                $r2sPayTerm = $readyToShipData->pay_term ?? '';
                $r2sPackingList = $readyToShipData->packing_list ?? 'No';
                $r2sNewPhoto = $readyToShipData->photo_mail_send ?? 'No';
                $item->readyToShipQty = $readyToShipQty;
                $r2sZone = trim((string) ($readyToShipData->area ?? ''));
            }
            $item->r2s_rate = $r2sRate;
            $item->r2s_has_record = $r2sHasRecord;
            $item->r2s_order_qty = $r2sOrderQty;
            $item->r2s_rec_qty = $r2sRecQty;
            $item->r2s_payment = $r2sPayment;
            $item->r2s_pay_term = $r2sPayTerm;
            $item->r2s_packing_list = $r2sPackingList;
            $item->r2s_new_photo = $r2sNewPhoto;
            $item->r2s_zone = $r2sZone;

            // MIP column should ONLY come from mfrg_progress table, no fallback to purchases
            $order_given = 0;
            $mipRate = 0;
            $mfrgReadyToShip = 'No'; // Default to 'No'
            $mfrgSupplier = '';
            $mfrgQtyRaw = 0;
            $mfrgPkgInst = 'No';
            $mfrgUManual = 'No';
            $mfrgCompliance = 'No';
            $mfrgOrderDate = '';
            if($mfrg->has($sheetSku)){
                $mfrgData = $mfrg->get($sheetSku);
                $mfrgSupplier = trim($mfrgData->supplier ?? '') ?: '';
                $mfrgReadyToShip = $mfrgData->ready_to_ship ?? 'No';
                $mfrgQtyRaw = (float) ($mfrgData->qty ?? 0);
                $mfrgPkgInst = $mfrgData->pkg_inst ?? 'No';
                $mfrgUManual = $mfrgData->u_manual ?? 'No';
                $mfrgCompliance = $mfrgData->compliance ?? 'No';
                $mfrgOrderDate = !empty($mfrgData->created_at) ? (string)$mfrgData->created_at : '';
                if($mfrgReadyToShip === 'No' || $mfrgReadyToShip === ''){
                    $order_given = (float) ($mfrgData->qty ?? 0);
                    $mipRate = (float) ($mfrgData->rate ?? 0);
                }
            }
            // Removed purchases table fallback - MIP should only show mfrg_progress data
            $item->order_given = $order_given;
            $item->mip_rate = $mipRate; // Store rate for MIP Value calculation
            $item->mfrg_ready_to_ship = $mfrgReadyToShip; // Store ready_to_ship status from mfrg_progress table
            // Prefer to_order_analysis.supplier_name (To Order / update-link) so Approval Required & Forecast match that page
            $item->mfrg_supplier = ($toOrderMeta !== null && $toOrderMeta->supplier_name !== null)
                ? (string) $toOrderMeta->supplier_name
                : $mfrgSupplier;
            $item->Category = $categoryBySku[$sheetSku] ?? '';
            // Zone of the row's supplier (read-only; edited on the Suppliers page).
            $item->supplier_zone = $supplierZoneByName[trim((string) $item->mfrg_supplier)] ?? '';
            $item->mfrg_qty = $mfrgQtyRaw;
            $item->pkg_inst = $mfrgPkgInst;
            $item->u_manual = $mfrgUManual;
            $item->compliance = $mfrgCompliance;
            $item->mfrg_order_date = $mfrgOrderDate;
            $cbmNum = is_numeric($item->{'CBM MSL'} ?? null) ? (float)($item->{'CBM MSL'}) : 0.0;
            $item->cbm = $cbmNum;
            // total_cbm is computed below after $item->msl is finalized — formula = MSL × CBM/unit.

            // LMP column data: lowest competitor price and total competitor count for this SKU.
            // Same source/format as /amazon-tabulator-view → users see consistent LMP numbers
            // across pages. We look up by the normalized SKU key the model builder uses.
            $lmpKey = AmazonSkuCompetitor::normalizeSkuKey($sheetSku);
            $lowestLmp = $lmpLowestLookup->get($lmpKey);
            $lmpEntries = $lmpDetailsLookup->get($lmpKey);
            $item->lmp_price = ($lowestLmp && isset($lowestLmp->price) && is_numeric($lowestLmp->price))
                ? round((float) $lowestLmp->price, 2)
                : null;
            $item->lmp_entries_total = $lmpEntries ? $lmpEntries->count() : 0;

            $months = [];
            foreach ($mslWindow as $wm) {
                $slot = $wm['y'].'-'.$wm['m'];
                $monthStart = Carbon::create($wm['y'], $wm['m'], 1)->toDateString();
                $coveredByRaw = $rawMinMonth && $monthStart >= $rawMinMonth;
                if ($coveredByRaw) {
                    $value = $lookupMonthQty($rawMonthsBySku, $rawMonthsBySkuNoSp, $rawMonthsByCanonical, $sheetSku, $slot) ?? 0;
                } else {
                    $value = $lookupMonthQty($histMonthsBySku, $histMonthsBySkuNoSp, $histMonthsByCanonical, $sheetSku, $slot) ?? 0;
                }
                $months[$wm['name']] = $value;
                $item->{$wm['name']} = $value;
            }

            if (array_sum($months) > 0 || $movementMap->has($sheetSku) || (int) ($item->L30 ?? 0) > 0) {
                $monthNames = ['Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'];
                $totalMonthCount = 0;
                $totalSum = 0;

                foreach ($monthNames as $month) {
                    $value = isset($months[$month]) && is_numeric($months[$month]) ? (int)$months[$month] : 0;
                    $item->{$month} = $value;
                    if ($value !== 0) $totalMonthCount++;
                    $totalSum += $value;
                }

                $item->{'Total'} = $totalSum;
                $item->{'Total month'} = $totalMonthCount;

                // MSL = sum of the TOP 4 highest-selling months of the LAST 2 YEARS
                // (the 12 months before the trailing window + the trailing 12 months).
                // The current month is partial, so its candidate is max(month-to-date, L30)
                // — L30 is a full 30-day sample and must not be counted on top of it.
                $l30Qty = (int) ($item->L30 ?? 0);
                $shopifyMonthSum = 0;
                $monthlyCandidates = [];
                foreach ($mslWindow as $wm) {
                    $shopifyVal = isset($months[$wm['name']]) && is_numeric($months[$wm['name']]) ? (int) $months[$wm['name']] : 0;
                    $shopifyMonthSum += $shopifyVal;
                    if ($wm['y'] === $mslCurrentY && $wm['m'] === $mslCurrentM) {
                        $shopifyVal = max($shopifyVal, $l30Qty);
                    }
                    $monthlyCandidates[] = $shopifyVal;
                }

                // Trailing-12-month basis (kept for Return Rate, whose returns are also 12 months).
                $item->return_basis_qty = $shopifyMonthSum + $l30Qty;

                $olderQtySlots = $lookupOlderSlots($olderQtyBySku, $olderQtyByNoSp, $olderQtyByCanon, $sheetSku);
                foreach ($olderQtySlots as $olderSlotQty) {
                    $monthlyCandidates[] = (int) $olderSlotQty;
                }

                rsort($monthlyCandidates);
                $topMonths = array_values(array_filter(
                    array_slice($monthlyCandidates, 0, 4),
                    fn ($qty) => $qty > 0
                ));
                $shopifyBasisQty = (int) array_sum($topMonths);
                $invAvailableMonths = count($topMonths);
                $msl = $shopifyBasisQty;
                $item->msl_shopify = (int) round($msl);
                $item->msl_basis_qty = $shopifyBasisQty;
                $item->msl_basis_months = $invAvailableMonths;
                $item->msl_top_months = $topMonths;
                $item->msl = (int) round($msl);

                $lp = is_numeric($item->{'LP'}) ? (float)$item->{'LP'} : 0;
                $item->{'MSL_C'} = round($msl * $lp / 4, 2);
                $item->{'MSL_SP'} = floor($shopifyb2c_price * $msl / 4);

                $amzPrc = $resolveAmazonPrice($sheetSku);
                $item->amz_prc = $amzPrc;
                $item->{'MSL_SP_AMZ'} = round($msl * $amzPrc / 4, 2);

                // Monthly average = MSL ÷ 4 (MSL is the sum of 4 peak months).
                $mAvg = $msl / 4;
                $item->m_avg = round($mAvg, 6);
                $moqVal = is_numeric($item->{'MOQ'} ?? null) ? (float) $item->{'MOQ'} : (float) preg_replace('/[^0-9.\-]/', '', (string) ($item->{'MOQ'} ?? ''));
                $item->TAT = $mAvg > 0 ? (int) round($moqVal / $mAvg) : null;
            } else {
                $l30Qty = (int) ($item->L30 ?? 0);
                $invNow = (int) ($item->INV ?? 0);
                $basisMonths = ($invNow > 0 || $l30Qty > 0) ? 1 : 0;
                // Only L30 exists: the single known month is the top month.
                $item->return_basis_qty = $l30Qty;
                $item->msl_basis_qty = $l30Qty;
                $item->msl_basis_months = $l30Qty > 0 ? 1 : 0;
                $item->msl_top_months = $l30Qty > 0 ? [$l30Qty] : [];
                $item->msl_shopify = $l30Qty;
                $item->msl = $item->msl_shopify;
                $item->amz_prc = $resolveAmazonPrice($sheetSku);
                $item->{'MSL_SP_AMZ'} = 0;
                $item->m_avg = round($l30Qty / 4, 6);
                $item->TAT = null;
            }

            // No MSL available (no sales in the 2-year window, no L30) → default MSL = 1 for child SKUs.
            // `msl_default` flags these rows so "No sales" warnings still work on the real (0) value.
            $item->msl_default = false;
            if (! $item->is_parent && (! is_numeric($item->msl ?? null) || (float) $item->msl <= 0)) {
                $item->msl = 1;
                $item->msl_default = true;
            }

            // Return Rate = returned qty (last 12 months) ÷ units sold over the MSL basis window.
            $item->return_qty = (int) ($returnQtyBySku[$sheetSku] ?? 0);
            $returnSoldQty = (float) ($item->return_basis_qty ?? $item->msl_basis_qty ?? 0);
            $item->return_sold_qty = (int) round($returnSoldQty);
            $item->return_rate = $returnSoldQty > 0
                ? round(($item->return_qty / $returnSoldQty) * 100, 1)
                : null;

            // Total CBM column on /forecast.analysis uses the formula:
            //     total_cbm = MSL (computed safety / min stock level) × CBM per unit
            // (previously used mfrg_qty × CBM, which represented current MIP order volume
            // rather than the target stock volume the column is meant to show).
            $mslForTotal = is_numeric($item->msl ?? null) ? (float) $item->msl : 0.0;
            $item->total_cbm = round($mslForTotal * $cbmNum, 4);

            $item->eff_roi_pct = null;
            $tatInt = $item->TAT ?? null;
            $nroiForEff = $item->avg_nroi_pct;
            if ($tatInt !== null && (int) $tatInt > 0 && $nroiForEff !== null && is_numeric($nroiForEff)) {
                $item->eff_roi_pct = (int) round(((float) $nroiForEff / (int) $tatInt) * 12);
            }

            $cp = (float)($item->{'CP'} ?? 0);
            $orderQty = (float)($item->order_given ?? 0);
            $readyToShipQty = (float)($item->readyToShipQty ?? 0);
            $transit = (float)($transitForSku->transit ?? 0);
            $transitRate = (float)($transitForSku->rate ?? 0);
            $transitValueCalculated = (float)($transitForSku->transit_value ?? 0);

            // MIP Value: Use qty * rate from mfrg_progress (like mfrg-in-progress page), fallback to CP * order_given if rate not available
            // For items with stage === 'mip', use rate * qty (matching mfrg-in-progress page calculation)
            if ($mipRate > 0 && $orderQty > 0) {
                $item->MIP_Value = round($mipRate * $orderQty, 2);
            } else {
                // Fallback to CP * order_given if rate not available
                $item->MIP_Value = round($cp * $orderQty, 2);
            }
            
            // R2S Value: Use qty * rate from ready_to_ship table (like ready-to-ship page), fallback to CP * readyToShipQty if rate not available
            // For items with stage === 'r2s', use rate * qty (matching ready-to-ship page calculation)
            if ($r2sRate > 0 && $readyToShipQty > 0) {
                $item->R2S_Value = round($r2sRate * $readyToShipQty, 2);
            } else {
                // Fallback to CP * readyToShipQty if rate not available
                $item->R2S_Value = round($cp * $readyToShipQty, 2);
            }
            
            // Transit Value: Use qty * rate from transit_container_details (like transit-container-details page), fallback to CP * transit if rate not available
            // In transit-container-details page: amount = (no_of_units * total_ctn) * rate for each row, then sum all rows
            // We've pre-calculated transit_value as sum of (qty * rate) for all rows with same SKU
            if ($transitValueCalculated > 0) {
                // Use pre-calculated value (sum of all (qty * rate) for this SKU from transit_container_details)
                $item->Transit_Value = round($transitValueCalculated, 2);
            } else if ($transit > 0 && $transitRate > 0) {
                // Fallback: if we have qty and rate, calculate directly
                $item->Transit_Value = round($transit * $transitRate, 2);
            } else {
                // Final fallback: CP * transit (for backward compatibility)
                $item->Transit_Value = round($cp * $transit, 2);
            }
            $item->r2s_amount = round(((float) $r2sOrderQty) * $cp, 0);

            // Multi-stage: a SKU can be in several stages at once (e.g. MIP 100
            // given AND some qty already in Transit). We derive the full SET of
            // active stages from the pipeline quantities and merge in any stored
            // manual-only flag (appr_req / all_good) that has no qty backing, so
            // manually-set statuses are never lost. The single `stage` field is
            // still populated (highest-priority active stage) for sorting and
            // backward compatibility with code that reads one value.
            $item->stages = [];
            if (! $item->is_parent) {
                $currentStage = strtolower(trim((string) ($item->stage ?? '')));

                $qtyTransit  = (float) ($item->transit ?? 0);
                $qtyR2s      = (float) ($item->readyToShipQty ?? 0);
                $qtyMip      = (float) ($item->order_given ?? 0);
                // 2 Order column = to_order_analysis approved qty only (not Appr.req MOQ)
                $qtyTwoOrder = (float) ($item->two_order_qty ?? 0);

                // Match Order column display: approved qty, else MOQ when 2 Ord >= 0,
                // no MIP/R2S, and NRP is not 2BDC/LATER — so Stage shows Order too.
                $mslForOrder = is_numeric($item->msl ?? null) ? (float) $item->msl : 0.0;
                $invForOrder = is_numeric($item->INV ?? null) ? (float) $item->INV : 0.0;
                $computedToOrder = (int) round($mslForOrder - $invForOrder - $qtyTransit - $qtyMip - $qtyR2s);
                $nrNorm = strtoupper(trim((string) ($item->nr ?? '')));
                $moqForOrder = is_numeric($item->{'MOQ'} ?? null)
                    ? (float) $item->{'MOQ'}
                    : (float) preg_replace('/[^0-9.\-]/', '', (string) ($item->{'MOQ'} ?? ''));
                $orderEligible = $computedToOrder >= 0
                    && $qtyMip == 0.0
                    && $qtyR2s == 0.0
                    && $nrNorm !== 'NR'
                    && $nrNorm !== 'LATER';
                $displayOrderQty = $qtyTwoOrder > 0
                    ? $qtyTwoOrder
                    : (($orderEligible && $moqForOrder > 0) ? $moqForOrder : 0.0);

                // Quantity-backed stages (order = left→right pipeline for display).
                $activeStages = [];
                if ($displayOrderQty > 0) { $activeStages[] = 'to_order_analysis'; }
                if ($qtyMip > 0)      { $activeStages[] = 'mip'; }
                if ($qtyR2s > 0)      { $activeStages[] = 'r2s'; }
                if ($qtyTransit > 0)  { $activeStages[] = 'transit'; }

                // Preserve a stored manual-only flag (appr_req / all_good) that has
                // no quantity column of its own. Quantity-backed stages
                // (order/mip/r2s/transit) are derived purely from their qty, so a
                // stale stored value with no backing qty is intentionally dropped.
                $isManualFlag = in_array($currentStage, ['appr_req', 'all_good'], true);
                if ($isManualFlag && ! in_array($currentStage, $activeStages, true)) {
                    if ($currentStage === 'appr_req') {
                        array_unshift($activeStages, 'appr_req'); // sits before the pipeline
                    } else {
                        $activeStages[] = $currentStage;           // all_good is terminal
                    }
                }

                $item->stages = array_values(array_unique($activeStages));

                // Primary single stage: highest-priority active stage.
                $primaryPriority = ['transit', 'r2s', 'mip', 'to_order_analysis', 'appr_req', 'all_good'];
                $primary = '';
                foreach ($primaryPriority as $candidate) {
                    if (in_array($candidate, $item->stages, true)) { $primary = $candidate; break; }
                }
                $item->stage = $primary;

                // Persist the derived primary back to DB only for SINGLE-stage rows
                // (exactly one qty-backed stage) — this keeps the historical
                // behaviour intact for the common case. When a SKU legitimately sits
                // in several stages at once we must NOT overwrite the stored stage,
                // because downstream pages (mfrg-in-progress, ready-to-ship, transit)
                // still filter on that single column and would otherwise drop the
                // row from a page where it still has real quantity. We also never
                // clobber a manual flag (appr_req / all_good).
                $qtyStageCount = ($qtyTransit > 0 ? 1 : 0)
                    + ($qtyR2s > 0 ? 1 : 0)
                    + ($qtyMip > 0 ? 1 : 0)
                    + ($displayOrderQty > 0 ? 1 : 0);
                if ($qtyStageCount === 1 && ! $isManualFlag && $currentStage !== $primary) {
                    $stagePendingUpdates[$sheetSku] = $primary;
                }
            } else {
                $parentStage = strtolower(trim((string) ($item->stage ?? '')));
                $item->stages = $parentStage !== '' ? [$parentStage] : [];
            }

            $item->product_master_moq = $productMasterMoq;

            $processedData[] = $item;
        }

        // Flush stage updates in one batch instead of per-row writes (skip when used read-only, e.g. To Order yellow sync)
        if ($persistDerivedForecastStages && !empty($stagePendingUpdates)) {
            $now = now();
            DB::transaction(function () use ($stagePendingUpdates, $now) {
                foreach ($stagePendingUpdates as $sku => $stage) {
                    DB::table('forecast_analysis')
                        ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                        ->update(['stage' => $stage, 'updated_at' => $now]);
                }
            });
        }

        return $processedData;
    }

    /**
     * Same row objects as the Forecast Analysis grid payload, without persisting pipeline-derived stages to DB.
     */
    public function getForecastAnalysisSnapshotRows(): array
    {
        return $this->buildForecastAnalysisData(false);
    }

    /**
     * Toolbar badge totals for /forecast.analysis — mirrors the initial ajaxResponse
     * aggregation in forecastAnalysis.blade.php (all child rows, no UI filters).
     *
     * @return array<string, int|float>
     */
    public function getForecastAnalysisBadgeTotals(): array
    {
        return $this->aggregateForecastToolbarBadges(
            $this->forecastAnalysisRowsForToolbar(false)
        );
    }

    /**
     * @return list<object>
     */
    private function forecastAnalysisRowsForToolbar(bool $persistDerivedForecastStages = false): array
    {
        $processedData = $this->buildForecastAnalysisData($persistDerivedForecastStages);

        $archivedKeySet = $this->buildArchivedSkuParentKeySet();
        if (! empty($archivedKeySet)) {
            $processedData = collect($processedData)->reject(function ($item) use ($archivedKeySet) {
                $sku = strtolower(trim((string) ($item->SKU ?? $item->sku ?? '')));
                $parent = strtolower(trim((string) ($item->Parent ?? $item->parent ?? '')));

                return isset($archivedKeySet[$sku.'|'.$parent])
                    || isset($archivedKeySet[$sku.'|']);
            })->values()->all();
        }

        return $processedData;
    }

    /**
     * @param  list<object>  $processedData
     * @return array<string, int|float>
     */
    private function aggregateForecastToolbarBadges(array $processedData): array
    {
        $children = collect($processedData)->filter(fn ($item) => ! ($item->is_parent ?? false));

        $totalMslC = $children->sum(fn ($item) => (float) ($item->{'MSL_C'} ?? 0));
        $totalMslSpAmz = $children->sum(fn ($item) => (float) ($item->{'MSL_SP_AMZ'} ?? 0));
        $totalTransitValue = $children->sum(
            fn ($item) => (float) ($item->transit ?? 0) * (float) ($item->{'CP'} ?? 0)
        );

        $totalInv = 0.0;
        $totalLp = 0.0;
        $totalMissing = 0.0;
        $totalMip = 0.0;
        $totalR2s = 0.0;
        $totalOrd = 0.0;
        $totalCbm = 0.0;
        $zeroStockCount = 0;
        $childCount = 0;

        foreach ($children as $item) {
            $childCount++;
            $inv = (float) ($item->INV ?? 0);

            $totalInv += (float) ($item->inv_value ?? 0);
            $totalLp += (float) ($item->lp_value ?? 0);
            $totalCbm += (float) ($item->total_cbm ?? 0);

            if ($inv <= 0) {
                $zeroStockCount++;
            }
            if ($inv === 0.0) {
                $totalMissing += (float) ($item->{'MSL_SP'} ?? 0);
            }

            $orderQty = (float) ($item->two_order_qty ?? 0);
            $cp = (float) ($item->CP ?? 0);
            if ($orderQty > 0) {
                $totalOrd += $orderQty * $cp;
            }

            $stageNorm = strtolower(trim((string) ($item->stage ?? '')));
            $readyToShip = trim((string) ($item->mfrg_ready_to_ship ?? 'No'));
            $nrNorm = strtoupper(trim((string) ($item->nr ?? '')));

            if ($stageNorm === 'mip' && $readyToShip !== 'Yes' && $nrNorm !== 'NR') {
                $qty = (float) ($item->order_given ?? 0);
                $rate = (float) ($item->mip_rate ?? 0);
                if ($qty > 0 && $rate > 0) {
                    $totalMip += $qty * $rate;
                }
            }

            if ($stageNorm === 'r2s' && $nrNorm !== 'NR') {
                $qty = (float) ($item->readyToShipQty ?? 0);
                $rate = (float) ($item->r2s_rate ?? 0);
                if ($qty > 0 && $rate > 0) {
                    $totalR2s += $qty * $rate;
                }
            }
        }

        return [
            'total_msl_c' => round($totalMslC, 2),
            'total_msl_sp_amz' => round($totalMslSpAmz, 2),
            'total_inv_value' => round($totalInv, 2),
            'total_lp_value' => round($totalLp, 2),
            'total_order_value' => round($totalOrd, 2),
            'total_minimal_msl' => round($totalMissing, 2),
            'total_mip_value' => round($totalMip, 2),
            'total_r2s_value' => round($totalR2s, 2),
            'total_transit_value' => round($totalTransitValue, 2),
            'total_cbm' => (int) round($totalCbm),
            'zero_stock_pct' => $childCount > 0 ? (int) round(($zeroStockCount / $childCount) * 100) : 0,
        ];
    }

    /**
     * Lightweight per-SKU category lookup used to refresh single rows after a save
     * (category is an override on the SKU, or derived from its supplier), so the
     * grid never needs a full reload.
     */
    public function rowCategories(\Illuminate\Http\Request $request)
    {
        $skus = array_values(array_unique(array_filter(array_map(
            fn ($s) => trim((string) $s),
            (array) $request->input('skus', [])
        ))));
        $skus = array_slice($skus, 0, 300);

        try {
            $map = $skus ? SupplierCategorySync::resolveCategoryMapForSkus($skus) : [];
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'categories' => $map]);
    }

    public function getViewForecastAnalysisData()
    {
        try {
            // Read-only: do not flush stage updates or Available % snapshots on every
            // table load (those writes made forecast.analysis feel stuck for 10–20s).
            $processedData = $this->forecastAnalysisRowsForToolbar(false);
            $badgeTotals = $this->aggregateForecastToolbarBadges($processedData);

            $children = collect($processedData)->filter(fn ($item) => ! ($item->is_parent ?? false));
            $totalMslSp = $children->sum(fn ($item) => (float) ($item->{'MSL_SP'} ?? 0));

            $availableStats = $this->computeAvailablePctFromRows($processedData);

            $payload = [
                'message'             => 'Data fetched successfully',
                'data'                => $processedData,
                'total_msl_c'         => $badgeTotals['total_msl_c'],
                'total_msl_sp'        => round($totalMslSp, 0),
                'total_msl_sp_amz'    => $badgeTotals['total_msl_sp_amz'],
                'total_transit_value' => $badgeTotals['total_transit_value'],
                'available_pct'       => $availableStats['pct'],
                'available_count'     => $availableStats['available'],
                'available_total'     => $availableStats['total'],
                'month_window'        => $this->forecastTrailingMonthWindow(),
                'status'              => 200,
            ];

            return response()->json($payload);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Something went wrong!',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Available % = share of child SKUs with INV > 0 (matches forecast badge).
     *
     * @param  array<int, object>  $rows
     * @return array{total: int, available: int, pct: float}
     */
    private function computeAvailablePctFromRows(array $rows): array
    {
        $total = 0;
        $available = 0;
        foreach ($rows as $item) {
            if (($item->is_parent ?? false) || ($item->isParent ?? false)) {
                continue;
            }
            $total++;
            $inv = (float) ($item->INV ?? 0);
            if ($inv > 0) {
                $available++;
            }
        }

        return [
            'total' => $total,
            'available' => $available,
            'pct' => $total > 0 ? round(($available / $total) * 100, 1) : 0.0,
        ];
    }

    private function persistAvailablePctSnapshot(float $pct, int $available, int $total): void
    {
        try {
            if (! Schema::hasTable('channel_master_daily_data')) {
                return;
            }

            $today = Carbon::now(self::AVAILABLE_PCT_TZ)->toDateString();
            $existing = ChannelMasterSummary::query()
                ->where('channel', self::AVAILABLE_PCT_CHANNEL)
                ->whereDate('snapshot_date', $today)
                ->first();
            $sd = is_array($existing?->summary_data) ? $existing->summary_data : [];
            $sd['available_pct'] = round($pct, 1);
            if ($total > 0) {
                $sd['available_count'] = $available;
                $sd['total_count'] = $total;
            }
            $sd['captured_at'] = Carbon::now(self::AVAILABLE_PCT_TZ)->toDateTimeString();

            ChannelMasterSummary::updateOrCreate(
                ['channel' => self::AVAILABLE_PCT_CHANNEL, 'snapshot_date' => $today],
                [
                    'summary_data' => $sd,
                    'notes' => 'Forecast Analysis Available % snapshot (Pacific)',
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('persistAvailablePctSnapshot failed: '.$e->getMessage());
        }
    }

    /**
     * History graph for Available % — same response shape as /channel-metric-chart-data.
     * GET /forecast-analysis/available-pct-history?days=30&badge_value=64
     */
    public function getAvailablePctHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        $badgeValue = $request->input('badge_value');
        $live = ($badgeValue !== null && $badgeValue !== '' && is_numeric($badgeValue))
            ? round((float) $badgeValue, 1)
            : null;

        if ($live === null) {
            try {
                $stats = $this->computeAvailablePctFromRows($this->forecastAnalysisRowsForToolbar(false));
                $live = (float) $stats['pct'];
            } catch (\Throwable $e) {
                $live = 0.0;
            }
        }

        $chartData = [];
        if (Schema::hasTable('channel_master_daily_data')) {
            $query = ChannelMasterSummary::query()
                ->where('channel', self::AVAILABLE_PCT_CHANNEL)
                ->orderBy('snapshot_date', 'asc');

            if ($days > 0) {
                $start = Carbon::now(self::AVAILABLE_PCT_TZ)->subDays(max($days - 1, 0))->toDateString();
                $query->whereDate('snapshot_date', '>=', $start);
            }

            $rows = $query->get(['snapshot_date', 'summary_data']);
            foreach ($rows as $row) {
                $dateKey = Carbon::parse($row->snapshot_date)->timezone(self::AVAILABLE_PCT_TZ)->toDateString();
                $sd = is_array($row->summary_data) ? $row->summary_data : [];
                $chartData[] = [
                    'date' => Carbon::parse($dateKey, self::AVAILABLE_PCT_TZ)->format('M d'),
                    'date_key' => $dateKey,
                    'value' => round((float) ($sd['available_pct'] ?? 0), 1),
                ];
            }
        }

        $todayKey = Carbon::now(self::AVAILABLE_PCT_TZ)->toDateString();
        $todayLabel = Carbon::now(self::AVAILABLE_PCT_TZ)->format('M d');
        $replaced = false;
        foreach ($chartData as &$point) {
            if (($point['date_key'] ?? '') === $todayKey) {
                $point['value'] = $live;
                $replaced = true;
            }
        }
        unset($point);

        if (! $replaced) {
            $chartData[] = [
                'date' => $todayLabel,
                'date_key' => $todayKey,
                'value' => $live,
            ];
        }

        // Persist today's live value so the next visit has history.
        $this->persistAvailablePctSnapshot($live, 0, 0);

        return response()->json([
            'success' => true,
            'data' => array_map(static function (array $p) {
                return [
                    'date' => $p['date'],
                    'value' => $p['value'],
                ];
            }, $chartData),
        ]);
    }

    public function forecastAnalysis(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        $allCategories = DB::table('categories')
            ->whereNull('deleted_at')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();

        // Executive list — dynamic from the users table (drives the Exec column
        // editor and the Exec filter dropdown).
        $execUsers = \App\Models\User::query()
            ->active()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $rankSettings = $this->loadProductRankingRuleSettings();

        return view('purchase-master.forecastAnalysis', [
            'mode' => $mode,
            'demo' => $demo,
            'allCategories' => $allCategories,
            'execUsers' => $execUsers,
            'supplierZones' => Supplier::where('type', 'Supplier')->get(['name', 'zone'])
                ->mapWithKeys(fn ($s) => [trim((string) $s->name) => trim((string) $s->zone)])
                ->all(),
            'rankRules' => $rankSettings['rules'],
        ]);
    }

    public function productRanking()
    {
        $settings = $this->loadProductRankingRuleSettings();

        return view('purchase-master.productRanking', [
            'rankRules' => $settings['rules'],
            'rankHiddenColumns' => $settings['hiddenColumns'],
            'multiFlags' => $this->loadProductRankingMultiFlags(),
        ]);
    }

    public function saveProductRankingMulti(Request $request)
    {
        if (! Schema::hasTable('product_ranking_multi_flags')) {
            return response()->json([
                'success' => false,
                'message' => 'Multi table is not ready.',
            ], 500);
        }

        $multi = strtoupper(trim((string) $request->input('multi', 'N'))) === 'Y' ? 'Y' : 'N';
        $skus = $request->input('skus', []);
        if (! is_array($skus)) {
            $skus = [$skus];
        }

        $saved = [];
        $updatedBy = Auth::user()->email ?? Auth::user()->name ?? null;

        foreach (array_slice($skus, 0, 500) as $sku) {
            $sku = strtoupper(trim((string) $sku));
            if ($sku === '' || str_contains($sku, 'PARENT')) {
                continue;
            }

            $existing = DB::table('product_ranking_multi_flags')->where('sku', $sku)->first();
            $payload = [
                'multi' => $multi,
                'updated_by' => $updatedBy,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('product_ranking_multi_flags')->where('id', $existing->id)->update($payload);
            } else {
                $payload['sku'] = $sku;
                $payload['created_at'] = now();
                DB::table('product_ranking_multi_flags')->insert($payload);
            }

            $saved[$sku] = $multi;
        }

        if ($saved === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select a child SKU first.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'multi' => $multi,
            'flags' => $saved,
        ]);
    }

    public function productRankingRules()
    {
        $settings = $this->loadProductRankingRuleSettings();

        return response()->json([
            'success' => true,
            'rules' => $settings['rules'],
            'hiddenColumns' => $settings['hiddenColumns'],
        ]);
    }

    public function saveProductRankingRules(Request $request)
    {
        $hiddenColumns = $this->normalizeProductRankingHiddenColumns($request->input('hiddenColumns', []));
        $rules = array_values(array_filter(
            $this->normalizeProductRankingRules($request->input('rules', [])),
            fn (array $rule) => ! in_array($rule['column'], $hiddenColumns, true)
        ));

        if (! Schema::hasTable('product_ranking_rule_settings')) {
            return response()->json([
                'success' => false,
                'message' => 'Rank rules table is not ready.',
            ], 500);
        }

        $payload = [
            'rules' => json_encode([
                'rules' => $rules,
                'hiddenColumns' => $hiddenColumns,
            ]),
            'updated_by' => Auth::user()->email ?? Auth::user()->name ?? null,
            'updated_at' => now(),
        ];

        $existing = DB::table('product_ranking_rule_settings')->orderBy('id')->first();
        if ($existing) {
            DB::table('product_ranking_rule_settings')->where('id', $existing->id)->update($payload);
        } else {
            $payload['created_at'] = now();
            DB::table('product_ranking_rule_settings')->insert($payload);
        }

        return response()->json([
            'success' => true,
            'rules' => $rules,
            'hiddenColumns' => $hiddenColumns,
        ]);
    }

    /**
     * @return array{rules: list<array{column: string, min: float|null, max: float|null, points: float}>, hiddenColumns: list<string>}
     */
    private function loadProductRankingRuleSettings(): array
    {
        if (! Schema::hasTable('product_ranking_rule_settings')) {
            return ['rules' => [], 'hiddenColumns' => []];
        }

        $row = DB::table('product_ranking_rule_settings')->orderBy('id')->first();
        if (! $row || $row->rules === null || $row->rules === '') {
            return ['rules' => [], 'hiddenColumns' => []];
        }

        $decoded = is_array($row->rules) ? $row->rules : json_decode((string) $row->rules, true);
        if (! is_array($decoded)) {
            return ['rules' => [], 'hiddenColumns' => []];
        }

        $hiddenColumns = $this->normalizeProductRankingHiddenColumns($decoded['hiddenColumns'] ?? []);
        $rawRules = array_is_list($decoded) ? $decoded : ($decoded['rules'] ?? []);
        $rules = array_values(array_filter(
            $this->normalizeProductRankingRules(is_array($rawRules) ? $rawRules : []),
            fn (array $rule) => ! in_array($rule['column'], $hiddenColumns, true)
        ));

        return [
            'rules' => $rules,
            'hiddenColumns' => $hiddenColumns,
        ];
    }

    /**
     * @return list<array{column: string, min: float|null, max: float|null, points: float}>
     */
    private function loadProductRankingRules(): array
    {
        return $this->loadProductRankingRuleSettings()['rules'];
    }

    /**
     * @param  mixed  $columns
     * @return list<string>
     */
    private function normalizeProductRankingHiddenColumns($columns): array
    {
        if (! is_array($columns)) {
            return [];
        }

        $allowed = ['INV', 'L30', 'DIL', 'return_rate', 'days_cover', 'monthly_sale', 'msl', 'MOQ', 'rating', 'TAT', 'avg_nroi_pct', 'avg_npft_pct'];
        $hidden = [];
        foreach ($columns as $column) {
            $column = trim((string) $column);
            if ($column !== '' && in_array($column, $allowed, true) && ! in_array($column, $hidden, true)) {
                $hidden[] = $column;
            }
        }

        return $hidden;
    }

    /**
     * @param  mixed  $rules
     * @return list<array{column: string, min: float|null, max: float|null, points: float}>
     */
    private function normalizeProductRankingRules($rules): array
    {
        if (! is_array($rules)) {
            return [];
        }

        $columns = ['INV', 'L30', 'DIL', 'return_rate', 'days_cover', 'monthly_sale', 'msl', 'MOQ', 'rating', 'TAT', 'avg_nroi_pct', 'avg_npft_pct'];
        $flat = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            if (isset($rule['ranges']) && is_array($rule['ranges'])) {
                foreach ($columns as $column) {
                    $range = is_array($rule['ranges'][$column] ?? null) ? $rule['ranges'][$column] : [];
                    $flat[] = [
                        'column' => $column,
                        'min' => $range['min'] ?? null,
                        'max' => $range['max'] ?? null,
                        'points' => 1,
                    ];
                }
                continue;
            }

            $flat[] = $rule;
        }

        $out = [];
        foreach (array_slice($flat, 0, 200) as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $column = trim((string) ($rule['column'] ?? ''));
            if (! in_array($column, $columns, true)) {
                continue;
            }

            $min = $this->nullableRankingNumber($rule['min'] ?? null);
            $max = $this->nullableRankingNumber($rule['max'] ?? null);
            if ($min === null && $max === null) {
                continue;
            }
            if ($min !== null && $max !== null && $max < $min) {
                [$min, $max] = [$max, $min];
            }

            $points = $rule['points'] ?? 1;
            $points = is_numeric($points) ? round((float) $points, 4) : 1.0;

            $out[] = [
                'column' => $column,
                'min' => $min,
                'max' => $max,
                'points' => $points,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function loadProductRankingMultiFlags(): array
    {
        if (! Schema::hasTable('product_ranking_multi_flags')) {
            return [];
        }

        $map = [];
        foreach (DB::table('product_ranking_multi_flags')->get(['sku', 'multi']) as $row) {
            $sku = strtoupper(trim((string) $row->sku));
            if ($sku === '') {
                continue;
            }
            $map[$sku] = strtoupper(trim((string) $row->multi)) === 'Y' ? 'Y' : 'N';
        }

        return $map;
    }

    private function nullableRankingNumber($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 4);
    }

    public function transit(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        return view('purchase-master.transit', [
            'mode' => $mode,
            'demo' => $demo,
        ]);
    }

    /**
     * Link a supplier to a parent (add parent to supplier's Parents list). Used from forecast analysis Supplier dropdown.
     */
    public function linkSupplierToParent(Request $request)
    {
        $supplierId = (int) $request->input('supplier_id');
        $parent = strtoupper(trim($request->input('parent') ?? ''));
        if (!$supplierId || $parent === '') {
            return response()->json(['success' => false, 'message' => 'Supplier and parent are required.']);
        }
        $supplier = Supplier::find($supplierId);
        if (!$supplier) {
            return response()->json(['success' => false, 'message' => 'Supplier not found.']);
        }
        $current = array_map('trim', explode(',', $supplier->parent ?? ''));
        $current = array_filter($current);
        $parentNormalized = strtoupper(trim($parent));
        if (!in_array($parentNormalized, array_map('strtoupper', $current))) {
            $current[] = $parent;
            $supplier->parent = implode(', ', $current);
            $supplier->save();
        }
        return response()->json(['success' => true, 'message' => 'Supplier linked to parent.', 'supplier_tag' => $supplier->name]);
    }

    /**
     * Auto-fill DOA (forecast_analysis.date_apprvl) for SKUs whose "2 Ord" is > 0.
     * 2 Ord is computed on the client, so the grid posts the SKUs that qualify.
     * Only stamps when DOA is currently empty; an existing DOA is never overwritten.
     *
     * Body: { items: [ { sku, parent }, ... ] }
     */
    public function stampDoaForPositiveTwoOrd(Request $request)
    {
        $items = $request->input('items', []);
        if (! is_array($items) || empty($items)) {
            return response()->json(['success' => true, 'stamped' => [], 'date' => now()->toDateString()]);
        }

        $today = now()->toDateString();
        $stamped = [];

        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $parent = trim((string) ($item['parent'] ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                continue;
            }

            $rows = DB::table('forecast_analysis')
                ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                ->get(['id', 'date_apprvl']);

            if ($rows->isEmpty()) {
                DB::table('forecast_analysis')->insert([
                    'sku'         => $sku,
                    'parent'      => $parent !== '' ? $parent : null,
                    'date_apprvl' => $today,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
                $this->logForecastAnalysisChange($sku, $parent, 'date_apprvl', null, $today);
                $stamped[] = $sku;
                continue;
            }

            // If any record already carries a DOA, leave it alone.
            $hasDoa = $rows->contains(fn ($r) => trim((string) ($r->date_apprvl ?? '')) !== '');
            if ($hasDoa) {
                continue;
            }

            DB::table('forecast_analysis')
                ->whereIn('id', $rows->pluck('id')->all())
                ->update(['date_apprvl' => $today, 'updated_at' => now()]);
            $this->logForecastAnalysisChange($sku, $parent, 'date_apprvl', null, $today);
            $stamped[] = $sku;
        }

        return response()->json(['success' => true, 'stamped' => $stamped, 'date' => $today]);
    }

    public function updateForcastSheet(Request $request)
    {
        $sku = trim((string) $request->input('sku'));
        $parent = trim((string) $request->input('parent'));
        $column = trim((string) $request->input('column'));
        $value = trim((string) $request->input('value', '')); // Avoid trim(null) on numeric-only posts

        // Supplier: single source of truth across to_order_analysis + mfrg_progress
        if (strtoupper($column) === 'SUPPLIER') {
            if ($sku === '') {
                return response()->json(['success' => false, 'message' => 'SKU is required']);
            }

            try {
                ToOrderSupplierSync::setSupplierForSku($sku, $value, $parent);
            } catch (\Throwable $e) {
                Log::error('Forecast supplier save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            return response()->json(['success' => true, 'message' => 'Supplier updated successfully']);
        }

        // Exec: single source of truth in to_order_analysis.exec (same as the
        // inline Exec column editor and MFRG In Progress).
        if (strtoupper($column) === 'EXEC') {
            try {
                ToOrderSkuFieldSync::setExecForSku($sku, $value, $parent !== '' ? $parent : null);
            } catch (\Throwable $e) {
                Log::error('Forecast exec save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            return response()->json(['success' => true, 'message' => 'Exec updated successfully']);
        }

        // Handle MOQ updates: save to forecast_analysis.approved_qty and to_order_analysis so forecast and to-order show same value
        if (strtoupper($column) === 'MOQ') {
            try {
                ToOrderSkuFieldSync::setMoqForSku($sku, $value, $parent !== '' ? $parent : null);
            } catch (\Throwable $e) {
                Log::error('Forecast MOQ save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            $this->logForecastAnalysisChange($sku, $parent, 'moq', null, is_numeric($value) ? (int) $value : null);

            return response()->json(['success' => true, 'message' => 'MOQ updated successfully']);
        }

        if (strtoupper($column) === 'CATEGORY') {
            try {
                SupplierCategorySync::setCategoryForSku($sku, $value, $parent !== '' ? $parent : null);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                Log::error('Forecast category save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            return response()->json(['success' => true, 'message' => 'Category updated successfully']);
        }

        // Handle CP updates: save to product_master Values->cp
        if (strtoupper($column) === 'CP') {
            $valueNum = is_numeric($value) ? (float) $value : null;
            $product = ProductMaster::whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])->first();
            if ($product) {
                $values = is_array($product->Values) ? $product->Values : (json_decode($product->Values ?? '{}', true) ?? []);
                $oldCp = $values['cp'] ?? null;
                $values['cp'] = $valueNum !== null ? $valueNum : '';
                $product->Values = $values;
                $product->save();
                $this->logForecastAnalysisChange($sku, $parent, 'cp', $oldCp, $valueNum);
                return response()->json(['success' => true, 'message' => 'CP updated successfully']);
            }
            $sourcing = SourcingProduct::mapBySku()[SourcingProduct::normalizeSku($sku)] ?? null;
            if ($sourcing) {
                $oldCp = $sourcing->cp;
                $sourcing->cp = $valueNum;
                $sourcing->save();
                $this->logForecastAnalysisChange($sku, $parent, 'cp', $oldCp, $valueNum);
                return response()->json(['success' => true, 'message' => 'CP updated successfully']);
            }
            return response()->json(['success' => false, 'message' => 'Product not found']);
        }

        // Handle CBM updates: save to product_master Values->cbm
        if (strtoupper($column) === 'CBM') {
            $valueNum = is_numeric($value) ? (float) $value : null;
            $product = ProductMaster::whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])->first();
            if ($product) {
                $values = is_array($product->Values) ? $product->Values : (json_decode($product->Values ?? '{}', true) ?? []);
                $oldCbm = $values['cbm'] ?? null;
                $values['cbm'] = $valueNum !== null ? $valueNum : '';
                $product->Values = $values;
                $product->save();
                $this->logForecastAnalysisChange($sku, $parent, 'cbm', $oldCbm, $valueNum);
                return response()->json(['success' => true, 'message' => 'CBM updated successfully']);
            }
            $sourcing = SourcingProduct::mapBySku()[SourcingProduct::normalizeSku($sku)] ?? null;
            if ($sourcing) {
                $oldCbm = $sourcing->cbm;
                $sourcing->cbm = $valueNum;
                $sourcing->save();
                $this->logForecastAnalysisChange($sku, $parent, 'cbm', $oldCbm, $valueNum);
                return response()->json(['success' => true, 'message' => 'CBM updated successfully']);
            }
            return response()->json(['success' => false, 'message' => 'Product not found']);
        }

        // Handle 2-Order updates: persist to to_order_analysis.approved_qty
        if (strtoupper($column) === 'ORDER') {
            if (!is_numeric($value)) {
                return response()->json(['success' => false, 'message' => 'Invalid order value']);
            }

            $valueNum = (float) $value;
            if ($valueNum < 0) {
                return response()->json(['success' => false, 'message' => 'Order cannot be negative']);
            }

            $skuUpper = strtoupper(trim($sku));
            $parentNorm = strtoupper(trim($parent));
            // Order qty > 0 always carries the Orders (to_order_analysis) stage.
            $orderStage = $valueNum > 0 ? 'to_order_analysis' : '';

            // Prefer the highest approved_qty across SKU rows as the "old" Order qty so
            // DOA is stamped only on a real <1 → >0 transition (not on every edit).
            $oldOrder = null;
            $existingDoa = null;
            $skuOrderRows = DB::table('to_order_analysis')
                ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->get(['id', 'approved_qty', 'date_apprvl', 'parent']);
            foreach ($skuOrderRows as $row) {
                $q = is_numeric($row->approved_qty) ? (float) $row->approved_qty : 0.0;
                if ($oldOrder === null || $q > (float) $oldOrder) {
                    $oldOrder = $row->approved_qty;
                }
                if ($existingDoa === null && ! empty($row->date_apprvl)) {
                    $existingDoa = $row->date_apprvl;
                }
            }
            if ($existingDoa === null) {
                $existingDoa = DB::table('forecast_analysis')
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->whereNotNull('date_apprvl')
                    ->where('date_apprvl', '!=', '')
                    ->orderByDesc('id')
                    ->value('date_apprvl');
            }

            $oldNum = is_numeric($oldOrder) ? (float) $oldOrder : 0.0;
            // Auto DOA when Order qty first crosses to >0, or when qty is >0 but DOA was never set.
            $stampDoa = $valueNum > 0.0 && ($oldNum < 1.0 || empty($existingDoa));
            $doaToday = now()->toDateString();

            $orderPayload = [
                'approved_qty' => $valueNum,
                'auth_user' => optional(Auth::user())->name,
                'updated_at' => now(),
                'deleted_at' => null,
            ];
            if ($stampDoa) {
                $orderPayload['date_apprvl'] = $doaToday;
            }
            if ($orderStage !== '') {
                $orderPayload['stage'] = $orderStage;
            }

            $updated = 0;
            if ($parentNorm !== '') {
                $updated = (int) DB::table('to_order_analysis')
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->whereRaw('TRIM(UPPER(COALESCE(parent, \'\'))) = ?', [$parentNorm])
                    ->update($orderPayload);
            }

            if ($updated === 0) {
                $updated = (int) DB::table('to_order_analysis')
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->update($orderPayload);
            }

            if ($updated === 0 && $sku !== '') {
                DB::table('to_order_analysis')->insert([
                    'sku' => $sku,
                    'parent' => $parent !== '' ? $parent : null,
                    'approved_qty' => $valueNum,
                    // New Order row with qty > 0 is a <1 → >0 transition.
                    'date_apprvl' => $valueNum > 0 ? $doaToday : null,
                    'stage' => $orderStage !== '' ? $orderStage : null,
                    'auth_user' => optional(Auth::user())->name,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'deleted_at' => null,
                ]);
                if ($valueNum > 0) {
                    $stampDoa = true;
                }
            }

            $this->logForecastAnalysisChange($sku, $parent, 'order', $oldOrder, $valueNum);

            // Auto-add Orders stage on forecast_analysis when Order qty > 0.
            // Do not overwrite a later pipeline stage (mip / r2s / transit).
            // Also stamp forecast DOA on the same <1 → >0 transition.
            if ($valueNum > 0) {
                $existingFa = DB::table('forecast_analysis')
                    ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                    ->orderByRaw("CASE WHEN stage IS NOT NULL AND stage != '' THEN 0 ELSE 1 END")
                    ->first();

                $faUpdate = ['updated_at' => now()];
                if ($stampDoa) {
                    $faUpdate['date_apprvl'] = $doaToday;
                }

                if ($existingFa) {
                    $currentStage = strtolower(trim((string) ($existingFa->stage ?? '')));
                    $laterStages = ['mip', 'r2s', 'transit'];
                    if ($currentStage !== 'to_order_analysis' && ! in_array($currentStage, $laterStages, true)) {
                        $faUpdate['stage'] = 'to_order_analysis';
                        DB::table('forecast_analysis')
                            ->where('id', $existingFa->id)
                            ->update($faUpdate);
                        $this->logForecastAnalysisChange($sku, $parent, 'stage', $currentStage, 'to_order_analysis');
                    } elseif ($stampDoa) {
                        DB::table('forecast_analysis')
                            ->where('id', $existingFa->id)
                            ->update($faUpdate);
                    }
                    if ($stampDoa) {
                        $this->logForecastAnalysisChange(
                            $sku,
                            $parent,
                            'date_apprvl',
                            $existingFa->date_apprvl ?? $existingDoa,
                            $doaToday
                        );
                    }
                } else {
                    DB::table('forecast_analysis')->insert([
                        'sku' => $sku,
                        'parent' => $parent !== '' ? $parent : null,
                        'stage' => 'to_order_analysis',
                        'date_apprvl' => $stampDoa || $valueNum > 0 ? $doaToday : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $this->logForecastAnalysisChange($sku, $parent, 'stage', null, 'to_order_analysis');
                    if ($stampDoa || $valueNum > 0) {
                        $this->logForecastAnalysisChange($sku, $parent, 'date_apprvl', null, $doaToday);
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Order updated successfully',
                'date_apprvl' => $stampDoa ? $doaToday : ($existingDoa ?: null),
                'doa_stamped' => $stampDoa,
            ]);
        }

        // Handle MIP updates: persist to mfrg_progress.qty (this is the page source for MIP column)
        if (strtoupper($column) === 'ORDER_GIVEN' || strtoupper($column) === 'MIP') {
            if (!is_numeric($value)) {
                return response()->json(['success' => false, 'message' => 'Invalid MIP value']);
            }

            $valueNum = (float) $value;
            if ($valueNum < 0) {
                return response()->json(['success' => false, 'message' => 'MIP cannot be negative']);
            }

            $skuUpper = strtoupper(trim($sku));
            $parentNorm = strtoupper(trim($parent));

            // Only touch MIP rows still in progress. Rows already marked ready_to_ship = 'Yes' have moved
            // to R2S; updating them here flipped them back to 'No' and duplicated/lost the R2S qty.
            $openMfrg = function ($q) {
                $q->whereNull('ready_to_ship')->orWhere('ready_to_ship', '')->orWhere('ready_to_ship', 'No');
            };

            $oldMip = null;
            $mipQuery = DB::table('mfrg_progress')
                ->whereNull('deleted_at')
                ->where($openMfrg)
                ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper]);
            if ($parentNorm !== '') {
                $mipQuery->whereRaw('TRIM(UPPER(COALESCE(parent, \'\'))) = ?', [$parentNorm]);
            }
            $mipRow = $mipQuery->orderByDesc('updated_at')->first();
            if ($mipRow) {
                $oldMip = $mipRow->qty;
            }

            $updated = 0;
            if ($parentNorm !== '') {
                $updated = (int) DB::table('mfrg_progress')
                    ->whereNull('deleted_at')
                    ->where($openMfrg)
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->whereRaw('TRIM(UPPER(COALESCE(parent, \'\'))) = ?', [$parentNorm])
                    ->update([
                        'qty' => $valueNum,
                        'ready_to_ship' => 'No',
                        'updated_at' => now(),
                    ]);
            }

            if ($updated === 0) {
                $updated = (int) DB::table('mfrg_progress')
                    ->whereNull('deleted_at')
                    ->where($openMfrg)
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->update([
                        'qty' => $valueNum,
                        'ready_to_ship' => 'No',
                        'updated_at' => now(),
                    ]);
            }

            if ($updated === 0 && $sku !== '') {
                DB::table('mfrg_progress')->insert([
                    'sku' => $sku,
                    'parent' => $parent !== '' ? $parent : null,
                    'qty' => $valueNum,
                    'ready_to_ship' => 'No',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->logForecastAnalysisChange($sku, $parent, 'mip', $oldMip, $valueNum);

            // Order -> MIP: the order qty that was just placed leaves the Order column.
            $orderRemaining = null;
            $moveOrderQty = (float) $request->input('move_order_qty', 0);
            if ($moveOrderQty > 0) {
                $orderRemaining = $this->consumeOrderForMipMove($sku, $parent, $moveOrderQty);
            }

            return response()->json([
                'success' => true,
                'message' => 'MIP updated successfully',
                'order_qty' => $orderRemaining,
            ]);
        }

        // Handle R2S updates: persist to ready_to_ship.qty
        if (strtoupper($column) === 'R2S' || strtoupper($column) === 'READYTOSHIPQTY') {
            if (!is_numeric($value)) {
                return response()->json(['success' => false, 'message' => 'Invalid R2S value']);
            }

            $valueNum = (float) $value;
            if ($valueNum < 0) {
                return response()->json(['success' => false, 'message' => 'R2S cannot be negative']);
            }

            $skuUpper = strtoupper(trim($sku));

            // Only touch rows still on Ready to Ship (transit_inv_status = 0). Rows already moved to
            // transit keep transit_inv_status = 1 and are ignored by the grid.
            //
            // The grid shows ONE R2S number per SKU = the SUM of all its open rows, so the value typed
            // here is the SKU's TOTAL. Writing it onto every open row multiplied it (2 rows x 50 = 100
            // shown), so edits never matched what was typed. Instead adjust the rows by the difference.
            $openRows = DB::table('ready_to_ship')
                ->whereNull('deleted_at')
                ->where('transit_inv_status', 0)
                ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();

            $oldR2s = $openRows->isNotEmpty()
                ? (float) $openRows->sum(fn ($r) => (float) ($r->qty ?? 0))
                : null;

            if ($openRows->isEmpty()) {
                if ($sku !== '') {
                    DB::table('ready_to_ship')->insert([
                        'sku'                => $sku,
                        'parent'             => $parent !== '' ? $parent : null,
                        'qty'                => $valueNum,
                        'transit_inv_status' => 0,
                        'auth_user'          => optional(Auth::user())->name,
                        'created_at'         => now(),
                        'updated_at'         => now(),
                    ]);
                }
            } else {
                $delta = $valueNum - (float) $oldR2s;
                if ($delta > 0) {
                    // Raise the newest row.
                    $newest = $openRows->first();
                    DB::table('ready_to_ship')->where('id', $newest->id)->update([
                        'qty'        => (float) ($newest->qty ?? 0) + $delta,
                        'updated_at' => now(),
                    ]);
                } elseif ($delta < 0) {
                    // Lower rows newest-first until the total equals the typed value.
                    $toRemove = -$delta;
                    foreach ($openRows as $r) {
                        if ($toRemove <= 0) {
                            break;
                        }
                        $rowQty = (float) ($r->qty ?? 0);
                        if ($rowQty <= 0) {
                            continue;
                        }
                        $take = min($rowQty, $toRemove);
                        DB::table('ready_to_ship')->where('id', $r->id)->update([
                            'qty'        => $rowQty - $take,
                            'updated_at' => now(),
                        ]);
                        $toRemove -= $take;
                    }
                }
            }

            $this->logForecastAnalysisChange($sku, $parent, 'r2s', $oldR2s, $valueNum);

            // Goods that move MIP -> R2S leave MIP: take the qty added to R2S out of open MIP.
            $mipRemaining = $this->consumeMipForR2sMove($sku, $parent, $valueNum - (float) ($oldR2s ?? 0));

            return response()->json([
                'success' => true,
                'message' => 'R2S updated successfully',
                'mip_qty' => $mipRemaining,
            ]);
        }

        // Handle TRANSIT_MOVE: write qty to transit_container_details, clear ready_to_ship, update stage
        if (strtoupper($column) === 'TRANSIT_MOVE') {
            $valueNum = is_numeric($value) ? (float) $value : 0;
            if ($valueNum <= 0) {
                return response()->json(['success' => false, 'message' => 'Invalid transit quantity']);
            }

            $skuUpper = strtoupper(trim($sku));

            // 1. Upsert transit_container_details (tab_name='Forecast' as the key for forecast-driven moves)
            $existingTransit = DB::table('transit_container_details')
                ->where('our_sku', $sku)
                ->where('tab_name', 'Forecast')
                ->whereNull('deleted_at')
                ->first();
            $oldTransit = $existingTransit ? $existingTransit->no_of_units : null;

            if ($existingTransit) {
                DB::table('transit_container_details')
                    ->where('id', $existingTransit->id)
                    ->update([
                        'no_of_units' => $valueNum,
                        'total_ctn'   => 1,
                        'parent'      => $parent !== '' ? $parent : null,
                        'status'      => '',
                        'updated_at'  => now(),
                    ]);
            } else {
                DB::table('transit_container_details')->insert([
                    'our_sku'     => $sku,
                    'tab_name'    => 'Forecast',
                    'parent'      => $parent !== '' ? $parent : null,
                    'no_of_units' => $valueNum,
                    'total_ctn'   => 1,
                    'status'      => '',
                    'auth_user'   => optional(Auth::user())->name,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
            }

            // 2. Reduce ready_to_ship by moved qty (partial move support)
            $skuUpper = strtoupper(trim($sku));
            $remainingR2s = 0.0;
            $activeRows = DB::table('ready_to_ship')
                ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                ->whereNull('deleted_at')
                ->where('transit_inv_status', 0)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();

            $toMove = $valueNum;
            foreach ($activeRows as $row) {
                if ($toMove <= 0) {
                    break;
                }
                $rowQty = (float) ($row->qty ?? 0);
                if ($rowQty <= 0) {
                    continue;
                }
                if ($toMove >= $rowQty) {
                    DB::table('ready_to_ship')->where('id', $row->id)->update([
                        'qty' => 0,
                        'transit_inv_status' => 1,
                        'updated_at' => now(),
                    ]);
                    $toMove -= $rowQty;
                } else {
                    DB::table('ready_to_ship')->where('id', $row->id)->update([
                        'qty' => $rowQty - $toMove,
                        'rec_qty' => null,
                        'updated_at' => now(),
                    ]);
                    $remainingR2s = $rowQty - $toMove;
                    $toMove = 0;
                }
            }

            if ($toMove > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Transit qty exceeds ready-to-ship balance for this SKU.',
                ], 422);
            }

            if ($remainingR2s <= 0) {
                $remainingR2s = (float) DB::table('ready_to_ship')
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
                    ->whereNull('deleted_at')
                    ->where('transit_inv_status', 0)
                    ->sum('qty');
            }

            // 3. Update forecast_analysis.stage from remaining R2S balance
            $newStage = $remainingR2s > 0 ? 'r2s' : 'transit';
            $existingFa = DB::table('forecast_analysis')
                ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                ->orderByRaw("CASE WHEN stage IS NOT NULL AND stage != '' THEN 0 ELSE 1 END")
                ->first();
            $oldStage = $existingFa ? $existingFa->stage : null;

            if ($existingFa) {
                DB::table('forecast_analysis')
                    ->where('id', $existingFa->id)
                    ->update(['stage' => $newStage, 'updated_at' => now()]);
            } else {
                DB::table('forecast_analysis')->insert([
                    'sku'        => $sku,
                    'parent'     => $parent !== '' ? $parent : null,
                    'stage'      => $newStage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->logForecastAnalysisChange($sku, $parent, 'transit', $oldTransit, $valueNum);
            $this->logForecastAnalysisChange($sku, $parent, 'stage', $oldStage, $newStage);

            return response()->json(['success' => true, 'message' => 'Moved to Transit successfully']);
        }

        $columnMap = [
            'Approved QTY' => 'approved_qty',
            'NR' => 'nr',
            'REQ' => 'req',
            'Hide' => 'hide',
            'Notes' => 'notes',
            'Clink' => 'clink',
            'Olink' => 'olink',
            'rfq_form_link' => 'rfq_form_link',
            'rfq_report' => 'rfq_report',
            'order_given' => 'order_given',
            'Transit' => 'transit',
            'Date of Appr' => 'date_apprvl',
            'Stage' => 'stage',
        ];

        $columnKey = $columnMap[$column] ?? null;

        if (!$columnKey) {
            return response()->json(['success' => false, 'message' => 'Invalid column']);
        }

        // Match by SKU only - prefer record with stage value if multiple exist
        $existing = DB::table('forecast_analysis')
            ->select('*')
            ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
            ->orderByRaw("CASE WHEN stage IS NOT NULL AND stage != '' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN nr IS NOT NULL AND nr != '' THEN 0 ELSE 1 END")
            ->first();

        if ($existing) {
            $currentValue = $existing->{$columnKey} ?? null;
            
            // Normalize NR values to uppercase
            if ($columnKey === 'nr' && !empty($value)) {
                $value = strtoupper(trim($value));
                // Ensure value is one of the valid options
                if (!in_array($value, ['REQ', 'NR', 'LATER'])) {
                    $value = 'REQ'; // Default to REQ if invalid
                }
            }

            // Normalize Stage values to lowercase
            if ($columnKey === 'stage' && !empty($value)) {
                $value = strtolower(trim($value));
                // Appr Req removed from Purchase stage dropdowns — reject set attempts.
                if ($value === 'appr_req') {
                    return response()->json(['success' => false, 'message' => 'Appr Req stage has been removed.'], 422);
                }
                $validStages = ['mip', 'r2s', 'transit', 'to_order_analysis', 'all_good'];
                if (!in_array($value, $validStages)) {
                    $value = ''; // Default to empty if invalid
                }
            }

            if ((string)$currentValue !== (string)$value) {
                DB::table('forecast_analysis')
                    ->where('id', $existing->id)
                    ->update([$columnKey => $value, 'updated_at' => now()]);
                $this->logForecastAnalysisChange($sku, $parent, $columnKey, $currentValue, $value);
            }

            if (strtolower($column) === 'stage'){
                $forecastApproved = isset($existing->approved_qty) && is_numeric($existing->approved_qty)
                    ? (float) $existing->approved_qty
                    : null;
                $orderQty = $this->resolveForecastOrderQty($sku, $forecastApproved);
                $stageLower = strtolower(trim((string) $value));


                if ($stageLower === 'to_order_analysis') {
                    $this->syncToOrderAnalysisForStage(
                        $sku,
                        $parent,
                        (string) ($currentValue ?? ''),
                        $orderQty,
                        $forecastApproved
                    );
                }

                if ($stageLower === 'mip') {
                    // Order placed (Order → MIP): blank the DOA; a new one is stamped on the next order cycle.
                    if (strtolower(trim((string) ($currentValue ?? ''))) !== 'mip') {
                        $this->clearDoaWhenOrderPlaced($sku, $parent);
                    }
                    // Always use resolved MOQ for MIP qty
                    $qtyToSet = (int) ($orderQty ?? 0);
                    
                    // Check if record exists - match by SKU only
                    $existingMfrg = DB::table('mfrg_progress')
                        ->whereNull('deleted_at')
                        ->where(function ($q) {
                            $q->whereNull('ready_to_ship')->orWhere('ready_to_ship', '')->orWhere('ready_to_ship', 'No');
                        })
                        ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                        ->orderByRaw("CASE WHEN ready_to_ship = 'No' THEN 0 ELSE 1 END")
                        ->first();
                    
                    if ($existingMfrg) {
                        // Update existing record - explicitly set qty to MOQ value
                        DB::table('mfrg_progress')
                            ->where('id', $existingMfrg->id)
                            ->update([
                                'qty' => $qtyToSet,
                                'ready_to_ship' => 'No',
                                'parent' => $parent, // Update parent if different
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                    } else {
                        // Insert new record
                        DB::table('mfrg_progress')->insert([
                            'sku' => $sku,
                            'parent' => $parent,
                            'qty' => $qtyToSet,
                            'ready_to_ship' => 'No',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                if(strtolower($value) === 'r2s'){
                    $r2sBefore = (float) DB::table('ready_to_ship')
                        ->whereNull('deleted_at')
                        ->where('transit_inv_status', 0)
                        ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim($sku))])
                        ->sum('qty');
                    $r2sTarget = (float) ($orderQty ?? 0);
                    $this->upsertReadyToShipQtyForSku($sku, $parent, $r2sTarget);
                    // MIP -> R2S: the goods leave MIP.
                    $this->consumeMipForR2sMove($sku, $parent, $r2sTarget - $r2sBefore);
                }

                // Multi-stage: a SKU can legitimately sit in several stages at once
                // (e.g. MIP 100 given AND some qty already in Transit). Setting a
                // stage now only ensures THAT stage's backing qty exists (handled
                // above) and never zeroes the other pipeline tables, so the earlier
                // stages are preserved. The load-time deriver keeps every active
                // stage rather than collapsing to one.
            }

            return response()->json(['success' => true, 'message' => 'Updated or already up-to-date']);
        } else {
            // Normalize NR values to uppercase before inserting
            if ($columnKey === 'nr' && !empty($value)) {
                $value = strtoupper(trim($value));
                // Ensure value is one of the valid options
                if (!in_array($value, ['REQ', 'NR', 'LATER'])) {
                    $value = 'REQ'; // Default to REQ if invalid
                }
            }

            // Normalize Stage values to lowercase before inserting
            if ($columnKey === 'stage' && !empty($value)) {
                $value = strtolower(trim($value));
                if ($value === 'appr_req') {
                    return response()->json(['success' => false, 'message' => 'Appr Req stage has been removed.'], 422);
                }
                $validStages = ['mip', 'r2s', 'transit', 'to_order_analysis', 'all_good'];
                if (!in_array($value, $validStages)) {
                    $value = ''; // Default to empty if invalid
                }
            }
            
            DB::table('forecast_analysis')->insert([
                'sku' => $sku,
                'parent' => $parent,
                $columnKey => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->logForecastAnalysisChange($sku, $parent, $columnKey, null, $value);

            if (strtolower($column) === 'stage'){
                $orderQty = $this->resolveForecastOrderQty($sku, null);
                $stageLower = strtolower(trim((string) $value));

                if ($stageLower === 'to_order_analysis') {
                    $this->syncToOrderAnalysisForStage($sku, $parent, '', $orderQty, null);
                }

                if ($stageLower === 'mip') {
                    // Order placed (Order → MIP): blank the DOA; a new one is stamped on the next order cycle.
                    $this->clearDoaWhenOrderPlaced($sku, $parent);
                    // Always use resolved MOQ for MIP qty
                    $qtyToSet = (int) ($orderQty ?? 0);
                    
                    // Check if record exists - match by SKU only
                    $existingMfrg = DB::table('mfrg_progress')
                        ->whereNull('deleted_at')
                        ->where(function ($q) {
                            $q->whereNull('ready_to_ship')->orWhere('ready_to_ship', '')->orWhere('ready_to_ship', 'No');
                        })
                        ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                        ->orderByRaw("CASE WHEN ready_to_ship = 'No' THEN 0 ELSE 1 END")
                        ->first();
                    
                    if ($existingMfrg) {
                        // Update existing record - explicitly set qty to MOQ value
                        DB::table('mfrg_progress')
                            ->where('id', $existingMfrg->id)
                            ->update([
                                'qty' => $qtyToSet,
                                'ready_to_ship' => 'No',
                                'parent' => $parent, // Update parent if different
                                'updated_at' => now(),
                            ]);
                    } else {
                        // Insert new record
                        DB::table('mfrg_progress')->insert([
                            'sku' => $sku,
                            'parent' => $parent,
                            'qty' => $qtyToSet,
                            'ready_to_ship' => 'No',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                if(strtolower($value) === 'r2s'){
                    $r2sBefore = (float) DB::table('ready_to_ship')
                        ->whereNull('deleted_at')
                        ->where('transit_inv_status', 0)
                        ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim($sku))])
                        ->sum('qty');
                    $r2sTarget = (float) ($orderQty ?? 0);
                    $this->upsertReadyToShipQtyForSku($sku, $parent, $r2sTarget);
                    // MIP -> R2S: the goods leave MIP.
                    $this->consumeMipForR2sMove($sku, $parent, $r2sTarget - $r2sBefore);
                }

                // Multi-stage: keep every other pipeline table intact so a SKU can
                // hold more than one active stage at once. Setting a stage only
                // seeds that stage's own backing qty (handled above).
            }

            return response()->json(['success' => true, 'message' => 'Inserted new row']);
        }
    }

    public function getSkuQuantity(Request $request)
    {
        try {
            $sku = $request->query('sku');
            $table = $request->query('table');

            if (!$sku) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU is required'
                ], 400);
            }

            // Normalize SKU
            $normalizeSku = fn($sku) => strtoupper(trim($sku));
            $normalizedSku = $normalizeSku($sku);

            $exists = false;
            $quantity = 0;

            switch ($table) {
                case 'mfrg-progress':
                    // Same rows the grid counts as MIP: still in progress (not yet Ready to Ship).
                    $mfrgRows = MfrgProgress::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
                        ->where(function ($q) {
                            $q->whereNull('ready_to_ship')
                                ->orWhere('ready_to_ship', '')
                                ->orWhere('ready_to_ship', 'No');
                        })
                        ->get();
                    if ($mfrgRows->isNotEmpty()) {
                        $exists = true;
                        $quantity = (float) $mfrgRows->sum(fn ($r) => (float) ($r->qty ?? 0));
                    }
                    break;

                case 'ready-to-ship':
                    // Same rows/qty the grid counts as R2S: open rows only (transit_inv_status = 0),
                    // summed `qty`. Rows already moved to transit must not be read as R2S.
                    $r2sRows = ReadyToShip::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
                        ->where('transit_inv_status', 0)
                        ->get();
                    if ($r2sRows->isNotEmpty()) {
                        $exists = true;
                        $quantity = (float) $r2sRows->sum(fn ($r) => (float) ($r->qty ?? 0));
                    }
                    break;

                case 'transit':
                    $transit = TransitContainerDetail::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
                        ->whereNull('deleted_at')
                        ->first();
                    if ($transit) {
                        $exists = true;
                        $quantity = floatval($transit->qty) ?: 0;
                    }
                    break;

                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid table name'
                    ], 400);
            }

            return response()->json([
                'success' => true,
                'exists' => $exists,
                'quantity' => $quantity
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get R2S (Ready to Ship) data for a specific supplier - used for MIP export
     */
    public function getR2sDataForExport(Request $request)
    {
        try {
            $supplier = $request->query('supplier');

            if (!$supplier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Supplier is required'
                ], 400);
            }

            // Normalize SKU function (same as R2S page)
            $normalizeSku = function ($sku) {
                if (empty($sku)) {
                    return '';
                }
                $sku = strtoupper(trim($sku));
                $sku = preg_replace('/\s+/u', ' ', $sku);
                $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);
                return trim($sku);
            };

            // Get product master data for supplier matching
            $supplierRows = Supplier::where('type', 'Supplier')->get(['name', 'parent']);
            $supplierMapByParent = [];
            foreach ($supplierRows as $row) {
                $parents = array_map('trim', explode(',', strtoupper($row->parent ?? '')));
                foreach ($parents as $parent) {
                    if (!empty($parent)) {
                        $supplierMapByParent[$parent][] = $row->name;
                    }
                }
            }

            // Get stage data from forecast_analysis - IMPORTANT: Only include SKUs with stage='r2s'
            $forecastData = DB::table('forecast_analysis')
                ->select('sku', 'stage')
                ->get()
                ->groupBy(function ($item) use ($normalizeSku) {
                    return $normalizeSku($item->sku);
                })
                ->map(function ($group) {
                    $withStage = $group->firstWhere('stage', '!=', null);
                    if ($withStage && !empty(trim((string) $withStage->stage))) {
                        return $withStage;
                    }
                    return $group->first();
                });

            // Find all SKUs that belong to this supplier AND have stage='r2s'
            $productMasterSkus = DB::table('product_master')
                ->whereNull('deleted_at')
                ->get(['sku', 'parent', 'Values']);

            $relevantSkus = [];
            foreach ($productMasterSkus as $prod) {
                $parent = strtoupper(trim($prod->parent ?? ''));
                if (!empty($parent) && isset($supplierMapByParent[$parent])) {
                    $suppliers = $supplierMapByParent[$parent];
                    if (in_array($supplier, $suppliers)) {
                        $normSku = $normalizeSku($prod->sku);
                        // Check if this SKU has stage='r2s' in forecast_analysis
                        if ($forecastData->has($normSku)) {
                            $forecast = $forecastData->get($normSku);
                            $stage = strtolower(trim($forecast->stage ?? ''));
                            if ($stage === 'r2s') {
                                $relevantSkus[] = $normSku;
                            }
                        }
                    }
                }
            }

            if (empty($relevantSkus)) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }

            // Get R2S data for these SKUs (that have stage='r2s')
            $r2sData = ReadyToShip::whereNull('deleted_at')
                ->where('transit_inv_status', 0)
                ->get()
                ->filter(function($item) use ($relevantSkus, $normalizeSku) {
                    return in_array($normalizeSku($item->sku), $relevantSkus);
                });

            // Get images from shopify_skus
            $shopifyImages = DB::table('shopify_skus')
                ->whereNotNull('image_src')
                ->where('image_src', '!=', '')
                ->get(['sku', 'image_src'])
                ->keyBy(function($item) use ($normalizeSku) {
                    return $normalizeSku($item->sku);
                });

            // Also get images from product_master
            $productMasterImages = [];
            foreach ($productMasterSkus as $prod) {
                $normSku = $normalizeSku($prod->sku);
                $valuesRaw = $prod->Values ?? '{}';
                $values = json_decode($valuesRaw, true);
                if (is_array($values) && !empty($values['image_path'])) {
                    $productMasterImages[$normSku] = 'storage/' . ltrim($values['image_path'], '/');
                }
            }

            $exportData = [];
            foreach ($r2sData as $r2s) {
                $sku = trim($r2s->sku ?? '');
                $normSku = $normalizeSku($sku);
                
                // Get image - prefer shopify, fallback to product_master
                $image = '';
                if (isset($shopifyImages[$normSku])) {
                    $image = $shopifyImages[$normSku]->image_src ?? '';
                } elseif (isset($productMasterImages[$normSku])) {
                    $image = $productMasterImages[$normSku];
                }

                // Only include rows with qty > 0
                $qty = (float)($r2s->qty ?? 0);
                if ($qty > 0) {
                    $exportData[] = [
                        'sku' => $sku,
                        'qty' => $qty,
                        'supplier' => $supplier,
                        'image' => $image,
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => $exportData
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Goods moved from MIP to Ready To Ship must stop counting as MIP.
     *
     * Takes $movedQty out of the SKU's open MIP rows (ready_to_ship No/empty, qty > 0), newest
     * first. A row that is fully moved is flagged ready_to_ship = 'Yes' (the MIP page's
     * "moved to R2S" marker, qty kept for history); a partly moved row just has its qty lowered.
     *
     * @return float MIP qty still open for the SKU afterwards
     */
    private function consumeMipForR2sMove(string $sku, ?string $parent, float $movedQty): float
    {
        $skuUpper = strtoupper(trim($sku));
        if ($skuUpper === '') {
            return 0.0;
        }

        $rows = DB::table('mfrg_progress')
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('ready_to_ship')->orWhere('ready_to_ship', '')->orWhere('ready_to_ship', 'No');
            })
            ->where('qty', '>', 0)
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $oldMip = (float) $rows->sum(fn ($r) => (float) ($r->qty ?? 0));
        if ($rows->isEmpty() || $movedQty <= 0) {
            return $oldMip;
        }

        $remaining = $movedQty;
        foreach ($rows as $r) {
            if ($remaining <= 0) {
                break;
            }
            $rowQty = (float) $r->qty;
            if ($remaining >= $rowQty) {
                DB::table('mfrg_progress')->where('id', $r->id)->update([
                    'ready_to_ship' => 'Yes',
                    'updated_at' => now(),
                ]);
                $remaining -= $rowQty;
            } else {
                DB::table('mfrg_progress')->where('id', $r->id)->update([
                    'qty' => $rowQty - $remaining,
                    'updated_at' => now(),
                ]);
                $remaining = 0;
            }
        }

        $newMip = max(0.0, $oldMip - $movedQty);
        $this->logForecastAnalysisChange($sku, $parent, 'mip', $oldMip, $newMip);

        return $newMip;
    }

    /**
     * Order -> MIP: qty that moves into MIP stops counting as Order.
     *
     * Takes $movedQty out of the SKU's to_order_analysis.approved_qty (rows for the same parent
     * first, then newest first). When the Order qty reaches 0 the order is considered placed,
     * so the Date of Approval is blanked (same as the Stage -> MIP flow).
     *
     * @return float Order qty still open for the SKU afterwards
     */
    private function consumeOrderForMipMove(string $sku, ?string $parent, float $movedQty): float
    {
        $skuUpper = strtoupper(trim($sku));
        if ($skuUpper === '') {
            return 0.0;
        }
        $parentNorm = strtoupper(trim((string) $parent));

        $rows = DB::table('to_order_analysis')
            ->whereNull('deleted_at')
            ->where('approved_qty', '>', 0)
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->orderByRaw('CASE WHEN TRIM(UPPER(COALESCE(parent, \'\'))) = ? THEN 0 ELSE 1 END', [$parentNorm])
            ->orderByDesc('id')
            ->get(['id', 'approved_qty']);

        $oldOrder = (float) $rows->sum(fn ($r) => (float) ($r->approved_qty ?? 0));
        if ($rows->isEmpty() || $movedQty <= 0) {
            return $oldOrder;
        }

        $remaining = $movedQty;
        foreach ($rows as $r) {
            if ($remaining <= 0) {
                break;
            }
            $rowQty = (float) $r->approved_qty;
            $take = min($rowQty, $remaining);
            DB::table('to_order_analysis')->where('id', $r->id)->update([
                'approved_qty' => $rowQty - $take,
                'updated_at' => now(),
            ]);
            $remaining -= $take;
        }

        $newOrder = max(0.0, $oldOrder - $movedQty);
        $this->logForecastAnalysisChange($sku, $parent, 'order', $oldOrder, $newOrder);

        if ($newOrder <= 0) {
            $this->clearDoaWhenOrderPlaced($sku, $parent);
        }

        return $newOrder;
    }

    /**
     * Upsert one active ready_to_ship row per SKU (merge duplicate parent variants).
     */
    private function upsertReadyToShipQtyForSku(string $sku, ?string $parent, float $qty): void
    {
        $skuUpper = strtoupper(trim($sku));
        if ($skuUpper === '') {
            return;
        }

        $rows = DB::table('ready_to_ship')
            ->whereNull('deleted_at')
            ->where('transit_inv_status', 0)
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $parentNorm = trim((string) ($parent ?? ''));

        if ($rows->isNotEmpty()) {
            $keep = $rows->first();
            DB::table('ready_to_ship')->where('id', $keep->id)->update([
                'qty' => $qty,
                'parent' => $parentNorm !== '' ? $parentNorm : ($keep->parent ?? null),
                'transit_inv_status' => 0,
                'deleted_at' => null,
                'auth_user' => optional(Auth::user())->name,
                'updated_at' => now(),
            ]);
            foreach ($rows->skip(1) as $dup) {
                DB::table('ready_to_ship')->where('id', $dup->id)->update([
                    'qty' => 0,
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return;
        }

        DB::table('ready_to_ship')->insert([
            'sku' => $sku,
            'parent' => $parentNorm !== '' ? $parentNorm : null,
            'qty' => $qty,
            'transit_inv_status' => 0,
            'auth_user' => optional(Auth::user())->name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * After R2S qty changes, set forecast stage to r2s when balance remains, else transit.
     */
    private function syncForecastStageFromRemainingR2s(string $sku): void
    {
        $skuUpper = strtoupper(trim($sku));
        if ($skuUpper === '') {
            return;
        }

        $remaining = (float) DB::table('ready_to_ship')
            ->whereNull('deleted_at')
            ->where('transit_inv_status', 0)
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->sum('qty');

        $newStage = $remaining > 0 ? 'r2s' : 'transit';

        DB::table('forecast_analysis')
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->update(['stage' => $newStage, 'updated_at' => now()]);
    }

    // -----------------------------------------------------------------------
    // Archive / Restore (president-only)
    //
    // Soft-archives a (sku, parent) pair on forecast_analysis by setting
    // archived_at = now(). The main view (getViewForecastAnalysisData) filters
    // these out. A dedicated restore page lists archived rows and lets the
    // president clear archived_at to bring rows back.
    //
    // Authorization is an exact-email check against 'president@5core.com'.
    // -----------------------------------------------------------------------

    private const PRESIDENT_EMAIL = 'president@5core.com';

    private function isPresidentUser(): bool
    {
        $email = strtolower(trim((string) optional(Auth::user())->email));
        return $email === self::PRESIDENT_EMAIL;
    }

    /**
     * Returns a map keyed by 'lowered_sku|lowered_parent' (and 'lowered_sku|' as a
     * parent-agnostic fallback) of every (sku, parent) pair that is currently
     * archived. Used by getViewForecastAnalysisData to exclude archived rows.
     */
    private function buildArchivedSkuParentKeySet(): array
    {
        $set = [];
        try {
            $rows = DB::table('forecast_analysis')
                ->whereNotNull('archived_at')
                ->get(['sku', 'parent']);
            foreach ($rows as $row) {
                $sku = strtolower(trim((string) ($row->sku ?? '')));
                if ($sku === '') continue;
                $parent = strtolower(trim((string) ($row->parent ?? '')));
                $set[$sku . '|' . $parent] = true;
                // Parent-agnostic fallback: if archived without a parent, still hide
                // any same-SKU row even when its row in the main view carries a parent.
                if ($parent === '') {
                    $set[$sku . '|'] = true;
                }
            }
        } catch (\Throwable $e) {
            // If the migration hasn't run yet, just return an empty set so the
            // main view keeps working.
        }
        return $set;
    }

    /**
     * Archive a batch of (sku, parent) rows. Body shape:
     *   { items: [ { sku, parent, stage?, nr?, req?, notes?, approved_qty?,
     *               order_given?, transit?, clink?, olink?, rfq_form_link?,
     *               rfq_report?, date_apprvl? }, ... ] }
     *
     * Upserts forecast_analysis. The optional snapshot fields are useful when the
     * row's displayed Stage / NR / Notes / etc. were derived (not actually stored
     * on forecast_analysis), so the Restore page can show what was archived.
     *
     * Overwrite policy:
     *   - INSERT (no existing forecast_analysis row): write the full snapshot.
     *   - UPDATE (existing row): each snapshot field that arrived non-empty
     *     overwrites the existing column value. Snapshot fields the frontend
     *     did NOT send (i.e. row data had them empty) are left alone, so the
     *     stored value in forecast_analysis is preserved if the displayed value
     *     for that field is genuinely blank.
     */
    public function archiveRows(Request $request)
    {
        if (!$this->isPresidentUser()) {
            return response()->json(['success' => false, 'message' => 'Not authorized.'], 403);
        }

        $items = $request->input('items', []);
        if (!is_array($items) || empty($items)) {
            return response()->json(['success' => false, 'message' => 'No items provided.']);
        }

        $now = now();
        $by = (string) (optional(Auth::user())->email ?? '');
        $count = 0;

        // Whitelisted snapshot fields (string + numeric variants of each get coerced).
        $stringFields  = ['stage', 'nr', 'req', 'notes', 'clink', 'olink', 'rfq_form_link', 'rfq_report', 'date_apprvl'];
        $numericFields = ['approved_qty', 'order_given', 'transit'];

        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $parent = trim((string) ($item['parent'] ?? ''));
            if ($sku === '') continue;

            // Build the snapshot from the optional fields the frontend sent.
            $snapshot = [];
            foreach ($stringFields as $f) {
                $v = trim((string) ($item[$f] ?? ''));
                if ($v !== '') {
                    if ($f === 'nr')    $v = strtoupper($v);
                    if ($f === 'stage') $v = strtolower($v);
                    $snapshot[$f] = $v;
                }
            }
            foreach ($numericFields as $f) {
                if (isset($item[$f]) && is_numeric($item[$f])) {
                    $snapshot[$f] = (int) $item[$f];
                }
            }

            $existing = DB::table('forecast_analysis')
                ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                ->whereRaw('TRIM(LOWER(COALESCE(parent, ""))) = ?', [strtolower($parent)])
                ->first();

            if ($existing) {
                // Any field that came through the snapshot (i.e. arrived non-empty
                // from the frontend) overwrites the existing value. Snapshot fields
                // that arrived empty/missing are not in $snapshot at all and are
                // therefore preserved.
                $update = array_merge($snapshot, [
                    'archived_at' => $now,
                    'archived_by' => $by,
                    'updated_at'  => $now,
                ]);
                DB::table('forecast_analysis')->where('id', $existing->id)->update($update);
            } else {
                DB::table('forecast_analysis')->insert(array_merge($snapshot, [
                    'sku'         => $sku,
                    'parent'      => $parent !== '' ? $parent : null,
                    'archived_at' => $now,
                    'archived_by' => $by,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]));
            }
            $count++;
        }

        return response()->json([
            'success' => true,
            'message' => 'Archived ' . $count . ' row(s).',
            'count'   => $count,
        ]);
    }

    /**
     * Restore a batch of archived rows by clearing archived_at / archived_by.
     * Same body shape as archiveRows.
     */
    public function restoreRows(Request $request)
    {
        if (!$this->isPresidentUser()) {
            return response()->json(['success' => false, 'message' => 'Not authorized.'], 403);
        }

        $items = $request->input('items', []);
        if (!is_array($items) || empty($items)) {
            return response()->json(['success' => false, 'message' => 'No items provided.']);
        }

        $count = 0;
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $parent = trim((string) ($item['parent'] ?? ''));
            if ($sku === '') continue;

            $updated = (int) DB::table('forecast_analysis')
                ->whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])
                ->whereRaw('TRIM(LOWER(COALESCE(parent, ""))) = ?', [strtolower($parent)])
                ->whereNotNull('archived_at')
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                    'updated_at'  => now(),
                ]);
            $count += $updated;
        }

        return response()->json([
            'success' => true,
            'message' => 'Restored ' . $count . ' row(s).',
            'count'   => $count,
        ]);
    }

    // -----------------------------------------------------------------------
    // Delete (archive) SKU from CP Master
    //
    // Soft-deletes the ProductMaster row (same "archive" CP Master uses; it can
    // be restored from /product_master/archived). Blocked while INV > 0. On
    // success, creates one one-time Task per Active channel asking the channel
    // owner to delete the same SKU on that marketplace; assignor is Sneha.
    // -----------------------------------------------------------------------

    private const SKU_DELETE_FALLBACK_ASSIGNEE = 'president@5core.com';

    public function deleteSku(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }
        if (stripos($sku, 'PARENT') === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Parent rows cannot be deleted here. Delete the child SKUs from CP Master instead.',
            ], 422);
        }

        $skuUpper = strtoupper($sku);

        $product = ProductMaster::whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])->first();
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'SKU not found in CP Master (it may already be archived).'], 404);
        }

        // Current inventory: same source as the INV column on this page (shopify_skus.inv).
        $inv = $this->currentInventoryForSku($sku);
        if ($inv > 0) {
            return response()->json([
                'success' => false,
                'blocked' => true,
                'inv' => $inv,
                'message' => "Cannot archive {$product->sku}: it still has {$inv} unit(s) in inventory. Inventory must be 0 before the SKU can be archived.",
            ], 422);
        }

        $sneha = $this->resolveSnehaUser();
        if (! $sneha) {
            return response()->json([
                'success' => false,
                'message' => 'Could not find the user "Sneha" to assign the channel tasks. Nothing was archived.',
            ], 422);
        }

        $channels = \App\Models\ChannelMaster::where('status', 'Active')
            ->orderBy('channel')
            ->get();

        $created = 0;
        $skipped = 0;
        $fallbackChannels = [];

        try {
            DB::transaction(function () use ($product, $channels, $sneha, &$created, &$skipped, &$fallbackChannels) {
                $product->deleted_by = Auth::id();
                $product->save();
                $product->delete();

                [$byId, $byEmail, $byName] = $this->activeUserLookups();
                $start = now();
                $due = $start->copy()->addDays(5);

                foreach ($channels as $channel) {
                    $channelName = trim((string) $channel->channel);
                    if ($channelName === '') {
                        continue;
                    }

                    $marker = 'sku_delete_' . strtolower(trim((string) $product->sku)) . '_' . $channel->id;
                    $exists = \App\Models\Task::where('link8', $marker)
                        ->whereNotIn('status', ['Done', 'Archived'])
                        ->exists();
                    if ($exists) {
                        $skipped++;
                        continue;
                    }

                    $owner = null;
                    if (! empty($channel->user_id) && isset($byId[(int) $channel->user_id])) {
                        $owner = $byId[(int) $channel->user_id];
                    } elseif (! empty($channel->executive)) {
                        $exec = strtolower(trim((string) $channel->executive));
                        $owner = $byEmail[$exec] ?? $byName[$exec] ?? null;
                    }
                    if (! $owner) {
                        $fallbackChannels[] = $channelName;
                    }
                    $assignee = $owner ? $owner->email : self::SKU_DELETE_FALLBACK_ASSIGNEE;

                    $data = [
                        'title' => "Delete SKU {$product->sku} from {$channelName}",
                        'description' => "SKU {$product->sku} was archived from CP Master (inventory is 0). "
                            . "Please delete / deactivate this SKU's listing on {$channelName} and mark this task done.",
                        'group' => 'Listing',
                        'priority' => 'High',
                        'assignor' => $sneha->email,
                        'assign_to' => $assignee,
                        'status' => 'Todo',
                        'eta_time' => 15,
                        'start_date' => $start,
                        'completion_date' => $due,
                        'due_date' => $due,
                        'completion_day' => 0,
                        'etc_done' => 0,
                        'is_missed' => 0,
                        'is_missed_track' => 0,
                        'workspace' => 0,
                        'order' => 0,
                        'task_id' => '',
                        'link1' => url('/forecast.analysis'),
                        'link2' => '',
                        'link3' => '',
                        'link4' => '',
                        'link5' => '',
                        'link6' => '',
                        'link7' => '',
                        'link8' => $marker,
                        'link9' => '',
                        'is_data_from' => 0,
                        'is_automate_task' => 0,
                        'task_type' => 'manual',
                        'rework_reason' => '',
                        'delete_rating' => 0,
                        'delete_feedback' => '',
                        'split_tasks' => 0,
                    ];
                    if (Schema::hasColumn('tasks', 'is_corrective_action')) {
                        $data['is_corrective_action'] = 0;
                    }

                    \App\Models\Task::create($data);
                    $created++;
                }
            });
        } catch (\Throwable $e) {
            Log::error('Forecast SKU delete failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to archive SKU. Nothing was changed. ' . $e->getMessage(),
            ], 500);
        }

        $message = "SKU {$product->sku} archived from CP Master. {$created} task(s) created (assignor: {$sneha->name}) to delete it on the marketplaces.";
        if ($skipped > 0) {
            $message .= " {$skipped} channel(s) already had an open task.";
        }
        if (! empty($fallbackChannels)) {
            $message .= ' No channel owner found for: ' . implode(', ', $fallbackChannels)
                . '; those tasks were assigned to ' . self::SKU_DELETE_FALLBACK_ASSIGNEE . '.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'tasks_created' => $created,
            'tasks_skipped' => $skipped,
        ]);
    }

    /** Shopify on-hand units for a SKU, matching the INV column (exact, then space-insensitive). */
    private function currentInventoryForSku(string $sku): int
    {
        $skuUpper = strtoupper(trim($sku));
        $rows = ShopifySku::whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])->get(['inv']);
        if ($rows->isEmpty()) {
            $rows = ShopifySku::whereRaw("REPLACE(UPPER(sku), ' ', '') = ?", [str_replace(' ', '', $skuUpper)])->get(['inv']);
        }

        return (int) $rows->sum(fn ($r) => (int) ($r->inv ?? 0));
    }

    private function resolveSnehaUser(): ?\App\Models\User
    {
        $matches = \App\Models\User::active()
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) LIKE ?', ['sneha%'])
                  ->orWhereRaw('LOWER(email) LIKE ?', ['sneha%']);
            })
            ->orderBy('id')
            ->get();

        if ($matches->isEmpty()) {
            return null;
        }

        return $matches->first(fn ($u) => strtolower(trim((string) $u->name)) === 'sneha') ?? $matches->first();
    }

    /** @return array{0: array<int,\App\Models\User>, 1: array<string,\App\Models\User>, 2: array<string,\App\Models\User>} */
    private function activeUserLookups(): array
    {
        $byId = $byEmail = $byName = [];
        foreach (\App\Models\User::active()->get(['id', 'name', 'email']) as $u) {
            $byId[(int) $u->id] = $u;
            $byEmail[strtolower(trim((string) $u->email))] = $u;
            $byName[strtolower(trim((string) $u->name))] ??= $u;
        }

        return [$byId, $byEmail, $byName];
    }

    /**
     * Render the president-only Restore page. The page shells out to
     * archivedForecastData() via AJAX for its row list.
     */
    public function archivedForecastView(Request $request)
    {
        if (!$this->isPresidentUser()) {
            abort(403);
        }
        return view('purchase-master.forecastAnalysisArchived');
    }

    /**
     * JSON list of archived rows for the Restore page table.
     *
     * Each row is enriched with light joins so the president can identify what
     * they're restoring without us running the (heavy) full buildForecastAnalysisData
     * pipeline: image, current INV from Shopify, supplier list per parent, and the
     * CP/CBM/MOQ that live on product_master.Values.
     */
    public function archivedForecastData(Request $request)
    {
        if (!$this->isPresidentUser()) {
            return response()->json(['success' => false, 'data' => [], 'message' => 'Not authorized.'], 403);
        }

        $archived = DB::table('forecast_analysis')
            ->whereNotNull('archived_at')
            ->orderByDesc('archived_at')
            ->get([
                'id', 'sku', 'parent', 'archived_at', 'archived_by',
                'approved_qty', 'nr', 'req', 'stage', 'notes', 'updated_at',
                'clink', 'olink', 'rfq_form_link', 'rfq_report', 'date_apprvl',
                'order_given', 'transit',
            ]);

        if ($archived->isEmpty()) {
            return response()->json(['success' => true, 'data' => [], 'count' => 0]);
        }

        // Build lookup keys (lower-trimmed sku) for the single-pass joins below.
        $skuKeys = $archived->map(function ($r) {
            return strtolower(trim((string) $r->sku));
        })->filter()->values()->all();
        $skuKeysUnique = array_unique($skuKeys);

        // product_master: image + CP/CBM/MOQ from Values JSON
        $productMaster = DB::table('product_master')
            ->whereNull('deleted_at')
            ->get(['sku', 'parent', 'Values'])
            ->keyBy(function ($p) {
                return strtolower(trim((string) $p->sku));
            });

        // shopify_skus: image fallback + current INV
        $shopify = DB::table('shopify_skus')
            ->whereIn(DB::raw('LOWER(TRIM(sku))'), $skuKeysUnique)
            ->get(['sku', 'image_src', 'inv'])
            ->keyBy(function ($s) {
                return strtolower(trim((string) $s->sku));
            });

        // supplier names per parent (suppliers.parent is a comma-delimited list of parents)
        $supplierByParent = [];
        $parents = $archived->pluck('parent')->filter()->map(function ($p) {
            return trim((string) $p);
        })->unique()->values()->all();
        if (!empty($parents)) {
            $supplierRows = DB::table('suppliers')->get(['name', 'parent']);
            foreach ($supplierRows as $sup) {
                $list = array_filter(array_map('trim', explode(',', (string) ($sup->parent ?? ''))));
                foreach ($list as $p) {
                    if (in_array($p, $parents, true)) {
                        $supplierByParent[$p][] = (string) $sup->name;
                    }
                }
            }
        }

        $data = $archived->map(function ($r) use ($productMaster, $shopify, $supplierByParent) {
            $key = strtolower(trim((string) $r->sku));
            $pm = $productMaster[$key] ?? null;
            $values = [];
            if ($pm && $pm->Values) {
                $values = is_array($pm->Values) ? $pm->Values : (json_decode($pm->Values, true) ?? []);
            }
            $sh = $shopify[$key] ?? null;
            $imageFromShopify = $sh ? ($sh->image_src ?? null) : null;
            $imageFromPm = $values['image_path'] ?? null;

            $parentName = (string) ($r->parent ?? '');
            $suppliers = isset($supplierByParent[$parentName]) ? array_unique($supplierByParent[$parentName]) : [];

            return (object) [
                'id'           => $r->id,
                'sku'          => $r->sku,
                'parent'       => $r->parent,
                'image'        => $imageFromShopify ?: $imageFromPm,
                'inv'          => $sh ? (int) ($sh->inv ?? 0) : 0,
                'cp'           => $values['cp'] ?? '',
                'cbm'          => $values['cbm'] ?? '',
                // mirror what the main view shows for MOQ: approved qty, else product-master MOQ
                'moq'          => ($r->approved_qty !== null && $r->approved_qty !== '')
                    ? $r->approved_qty
                    : (is_numeric($values['moq'] ?? null) ? $values['moq'] : null),
                'approved_qty' => $r->approved_qty,
                'nr'           => $r->nr,
                'req'          => $r->req,
                'stage'        => $r->stage,
                'notes'        => $r->notes,
                'clink'        => $r->clink,
                'olink'        => $r->olink,
                'rfq_form_link'=> $r->rfq_form_link,
                'rfq_report'   => $r->rfq_report,
                'date_apprvl'  => $r->date_apprvl,
                'order_given'  => $r->order_given,
                'transit'      => $r->transit,
                'suppliers'    => implode(', ', $suppliers),
                'archived_at'  => $r->archived_at,
                'archived_by'  => $r->archived_by,
                'updated_at'   => $r->updated_at,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data'    => $data,
            'count'   => $data->count(),
        ]);
    }

    /** Human-readable labels for forecast history field keys. */
    private static function forecastHistoryFieldLabels(): array
    {
        return [
            'moq' => 'MOQ (Approved Qty)',
            'cp' => 'CP',
            'cbm' => 'CBM',
            'order' => 'Order',
            'mip' => 'MIP',
            'r2s' => 'R2S',
            'transit' => 'Transit',
            'stage' => 'Stage',
            'nr' => 'NR',
            'req' => 'REQ',
            'hide' => 'Hide',
            'notes' => 'Notes',
            'clink' => 'Clink',
            'olink' => 'Olink',
            'rfq_form_link' => 'RFQ Form Link',
            'rfq_report' => 'RFQ Report',
            'order_given' => 'Order Given',
            'date_apprvl' => 'Date of Appr',
            'approved_qty' => 'Approved Qty',
        ];
    }

    private function forecastHistoryValuesEqual($a, $b): bool
    {
        $isEmpty = function ($v): bool {
            return $v === null || $v === '' || (is_array($v) && empty($v));
        };
        if ($isEmpty($a) && $isEmpty($b)) {
            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.000001;
        }

        return (string) $a === (string) $b;
    }

    private function forecastHistoryStringify($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_array($v) || is_object($v)) {
            return json_encode($v);
        }

        return (string) $v;
    }

    /**
     * Stage moved to MIP = the order was placed, so the Date of Approval is no longer valid.
     * Blank it everywhere; the next time the SKU needs an order (Order column red → yellow)
     * the existing auto-stamp logic enters a new DOA.
     */
    private function clearDoaWhenOrderPlaced(string $sku, ?string $parent): void
    {
        try {
            $previous = \App\Services\ToOrderSkuFieldSync::clearDoaForSku($sku);
            if ($previous !== null) {
                $this->logForecastAnalysisChange($sku, $parent, 'date_apprvl', $previous, null);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to clear DOA after MIP move: '.$e->getMessage());
        }
    }

    private function logForecastAnalysisChange(string $sku, ?string $parent, string $field, $oldValue, $newValue): void
    {
        if ($this->forecastHistoryValuesEqual($oldValue, $newValue)) {
            return;
        }

        try {
            ForecastAnalysisHistory::insert([
                'sku' => $sku,
                'parent' => $parent !== '' ? $parent : null,
                'field' => $field,
                'old_value' => $this->forecastHistoryStringify($oldValue),
                'new_value' => $this->forecastHistoryStringify($newValue),
                'updated_by' => Auth::user()?->name ?? 'N/A',
                'updated_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to record forecast analysis history: '.$e->getMessage());
        }
    }

    /**
     * GET /forecast-analysis/history?sku=&parent=
     * Returns the change-log for one forecast row, newest first.
     */
    public function getForecastAnalysisHistory(Request $request)
    {
        $sku = trim((string) $request->query('sku', ''));
        $parent = trim((string) $request->query('parent', ''));

        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 400);
        }

        $labels = self::forecastHistoryFieldLabels();
        $query = ForecastAnalysisHistory::whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper($sku)]);

        if ($parent !== '') {
            $query->whereRaw('TRIM(UPPER(COALESCE(parent, \'\'))) = ?', [strtoupper($parent)]);
        }

        $history = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(function ($h) use ($labels) {
                return [
                    'id' => $h->id,
                    'field' => $h->field,
                    'field_label' => $labels[$h->field] ?? $h->field,
                    'old_value' => $h->old_value,
                    'new_value' => $h->new_value,
                    'updated_by' => $h->updated_by ?: 'N/A',
                    'updated_at' => $h->updated_at
                        ? Carbon::parse($h->updated_at)->timezone('America/New_York')->format('m-d-Y H:i')
                        : null,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'parent' => $parent !== '' ? $parent : null,
            'history' => $history,
        ]);
    }

    /**
     * Resolve order qty for stage transitions — prefer forecast approved_qty, then product master MOQ.
     */
    private function resolveForecastOrderQty(string $sku, ?float $forecastApprovedQty = null): ?float
    {
        if ($forecastApprovedQty !== null && is_numeric($forecastApprovedQty) && (float) $forecastApprovedQty > 0) {
            return (float) $forecastApprovedQty;
        }

        $product = ProductMaster::whereRaw('TRIM(LOWER(sku)) = ?', [strtolower($sku)])->first();
        if ($product && $product->Values) {
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            $moqValue = $values['moq'] ?? null;
            if (is_numeric($moqValue) && (float) $moqValue > 0) {
                return (float) $moqValue;
            }
        }

        return null;
    }

    /**
     * When stage moves from appr_req → to_order_analysis, stamp DOA on the
     * to_order_analysis row (matched by normalized SKU) and keep approved_qty.
     */
    private function syncToOrderAnalysisForStage(
        string $sku,
        string $parent,
        string $previousStage,
        $fallbackOrderQty,
        $forecastApprovedQty = null
    ): void {
        $skuUpper = strtoupper(trim($sku));
        if ($skuUpper === '') {
            return;
        }

        $existingOrder = DB::table('to_order_analysis')
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$skuUpper])
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->first();

        $orderQty = $existingOrder->approved_qty ?? $forecastApprovedQty ?? $fallbackOrderQty;
        if (! is_numeric($orderQty) || (float) $orderQty <= 0) {
            $orderQty = $this->resolveForecastOrderQty($sku, is_numeric($forecastApprovedQty) ? (float) $forecastApprovedQty : null);
        }

        $payload = [
            'approved_qty' => $orderQty,
            'stage' => 'to_order_analysis',
            'auth_user' => optional(Auth::user())->name,
            'updated_at' => now(),
            'deleted_at' => null,
        ];

        // Auto DOA when Order qty first becomes > 0 (<1 → >0), or legacy appr_req → Order.
        $prevQty = is_numeric($existingOrder->approved_qty ?? null) ? (float) $existingOrder->approved_qty : 0.0;
        $nextQty = is_numeric($orderQty) ? (float) $orderQty : 0.0;
        $stampDoa = (strtolower(trim($previousStage)) === 'appr_req')
            || ($prevQty < 1.0 && $nextQty > 0.0)
            || ($existingOrder === null && $nextQty > 0.0);
        if ($stampDoa) {
            $payload['date_apprvl'] = now()->toDateString();
        }

        if ($existingOrder) {
            DB::table('to_order_analysis')->where('id', $existingOrder->id)->update($payload);

            return;
        }

        DB::table('to_order_analysis')->insert(array_merge($payload, [
            'sku' => $skuUpper,
            'parent' => $parent !== '' ? $parent : null,
            'created_at' => now(),
        ]));
    }

    public function potentialSaleLoss(Request $request)
    {
        return view('purchase-master.potentialSaleLoss', [
            'usdInrRate' => $this->usdInrRate(),
        ]);
    }

    /**
     * INR per 1 USD: latest rate stored on payroll months, else fetched live (cached 6h).
     */
    private function usdInrRate(): ?float
    {
        try {
            $stored = \App\Models\PayrollMonth::whereNotNull('inr_usd_rate')
                ->where('inr_usd_rate', '>', 0)
                ->orderByDesc('period_start')
                ->orderByDesc('id')
                ->value('inr_usd_rate');
            if ($stored) {
                return (float) $stored;
            }

            return Cache::remember('psl_usd_inr_rate', 6 * 3600, function () {
                return app(\App\Services\PayrollFxRateService::class)->fetchInrPerUnit('USD', now());
            });
        } catch (\Throwable $e) {
            Log::warning('Potential sale loss USD→INR rate unavailable', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Same forecast rows as Purchase Forecast Analysis, plus the Price Increase
     * avg price (latest pricing_master_daily_snapshots_sku.avg_price).
     * Monthly sale = MSL / 4. Monthly loss = avg price × monthly sale.
     */
    public function potentialSaleLossData()
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(180);

        try {
            $built = $this->buildPotentialSaleLossRows();

            return response()->json([
                'message' => 'Data fetched successfully',
                'data' => $built['rows'],
                'month_window' => array_map(static function (array $slot) {
                    return [
                        'name' => $slot['name'] ?? '',
                        'label' => $slot['label'] ?? '',
                    ];
                }, $built['window']),
                'price_as_of' => $built['price_as_of'],
                'status' => 200,
            ]);
        } catch (\Throwable $e) {
            Log::error('potentialSaleLossData failed: '.$e->getMessage());

            return response()->json([
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Badge totals for the daily snapshot (badges:save-all → badges_data + badges_data_histories).
     * Same rows as the page's default view: zero-inventory SKUs only.
     *
     * @return array<string, float>
     */
    public function getPotentialSaleLossBadgeTotals(): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(180);

        $built = $this->buildPotentialSaleLossRows();
        $monthly = 0.0;
        foreach ($built['rows'] as $row) {
            if ((float) $row['INV'] === 0.0) {
                $monthly += (float) $row['monthly_loss'];
            }
        }
        $monthly = round($monthly, 2);
        $daily = round($monthly / 30, 2);

        $totals = [
            'monthly_loss' => $monthly,
            'daily_loss' => $daily,
        ];

        $rate = $this->usdInrRate();
        if ($rate) {
            $totals['monthly_loss_inr'] = round($monthly * $rate, 2);
            $totals['daily_loss_inr'] = round($daily * $rate, 2);
        }

        return $totals;
    }

    /**
     * Daily history of one Potential Sale Loss badge (same shape as the Active-channel metric chart).
     * Live value for today is pinned last when the page sends it.
     */
    public function potentialSaleLossHistory(Request $request)
    {
        $field = (string) $request->query('field', 'monthly_loss');
        if (! in_array($field, ['monthly_loss', 'daily_loss', 'monthly_loss_inr', 'daily_loss_inr'], true)) {
            return response()->json(['success' => false, 'message' => 'Unknown badge.'], 422);
        }

        $days = (int) $request->query('days', 30);
        $live = $request->query('badge_value');
        $liveValue = ($live !== null && $live !== '' && is_numeric($live)) ? (float) $live : null;

        $points = \App\Models\BadgeDataHistory::series(
            \App\Support\Badges\PotentialSaleLossBadgeCalculator::PAGE_NAME,
            $field,
            $days > 0 ? $days : 365,
            $liveValue
        );

        return response()->json([
            'success' => true,
            'data' => array_map(
                static fn (array $p) => ['date' => $p['date'], 'value' => $p['value']],
                $points
            ),
        ]);
    }

    /**
     * Badge tones (green/red/gray vs the previous saved day) for the trend dots.
     */
    public function potentialSaleLossTones(Request $request)
    {
        $page = \App\Support\Badges\PotentialSaleLossBadgeCalculator::PAGE_NAME;
        $tones = [];
        foreach (['monthly_loss', 'daily_loss', 'monthly_loss_inr', 'daily_loss_inr'] as $field) {
            $value = $request->query($field);
            $tones[$field] = \App\Models\BadgeDataHistory::toneFor(
                $page,
                $field,
                is_numeric($value) ? (float) $value : null
            );
        }

        return response()->json(['success' => true, 'tones' => $tones]);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, window: array<int, array<string, mixed>>, price_as_of: ?string}
     */
    private function buildPotentialSaleLossRows(): array
    {
        $processed = $this->forecastAnalysisRowsForToolbar(false);
        $priceBook = $this->latestPriceIncreaseAvgBySku();
        $prices = $priceBook['prices'];
        $window = $this->forecastTrailingMonthWindow();

        $rows = [];
        foreach ($processed as $item) {
            if ($item->is_parent ?? false) {
                continue;
            }
            $sku = trim((string) ($item->SKU ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }

            $inv = (float) ($item->INV ?? 0);
            $l30 = (float) ($item->L30 ?? 0);
            $msl = is_numeric($item->msl ?? null) ? (float) $item->msl : 0.0;
            $monthlySale = $msl / 4;
            $transit = (float) ($item->transit ?? 0);
            $r2s = (float) ($item->readyToShipQty ?? 0);
            $mip = (float) ($item->order_given ?? 0);
            $avgPrice = $this->lookupAvgPrice($prices, $sku);
            $monthlyLoss = round($avgPrice * $monthlySale, 2);

            $months = [];
            foreach ($window as $slot) {
                $name = (string) ($slot['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $months[$name] = (int) ($item->{$name} ?? 0);
            }

            $rows[] = [
                'Image' => $item->Image ?? '',
                'has_image' => ! empty($item->Image) ? '1' : '0',
                'Parent' => (string) ($item->Parent ?? ''),
                'SKU' => $sku,
                'INV' => $inv,
                'L30' => $l30,
                'dil' => $inv > 0 ? round($l30 / $inv, 6) : null,
                'monthly_sale' => round($monthlySale, 2),
                'avg_price' => $avgPrice,
                'monthly_loss' => $monthlyLoss,
                'daily_loss' => round($monthlyLoss / 30, 2),
                'transit' => $transit,
                'containerName' => (string) ($item->containerName ?? ''),
                'readyToShipQty' => $r2s,
                'order_given' => $mip,
                'to_order' => (int) round($msl - $inv - $transit - $mip - $r2s),
                'months' => $months,
            ];
        }

        usort($rows, function (array $a, array $b) {
            return ($b['monthly_loss'] <=> $a['monthly_loss']) ?: strcmp($a['SKU'], $b['SKU']);
        });

        return [
            'rows' => $rows,
            'window' => $window,
            'price_as_of' => $priceBook['date'],
        ];
    }

    /**
     * Latest avg price written by /price-increase (pricing master daily snapshot).
     *
     * @return array{date: ?string, prices: array<string, float>}
     */
    private function latestPriceIncreaseAvgBySku(): array
    {
        $table = 'pricing_master_daily_snapshots_sku';
        if (! Schema::hasTable($table)) {
            return ['date' => null, 'prices' => []];
        }

        try {
            $date = DB::table($table)->max('snapshot_date');
            if (! $date) {
                return ['date' => null, 'prices' => []];
            }

            $prices = [];
            foreach (DB::table($table)->where('snapshot_date', $date)->get(['sku', 'avg_price']) as $row) {
                $key = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($row->sku ?? ''))) ?? '');
                if ($key === '') {
                    continue;
                }
                $price = (is_numeric($row->avg_price ?? null) && (float) $row->avg_price > 0)
                    ? round((float) $row->avg_price, 2)
                    : 0.0;
                $prices[$key] = $price;
                $compact = str_replace(' ', '', $key);
                if ($compact !== '' && $compact !== $key) {
                    $prices[$compact] = $price;
                }
            }

            return ['date' => (string) $date, 'prices' => $prices];
        } catch (\Throwable $e) {
            Log::warning('Potential sale loss avg price lookup failed: '.$e->getMessage());

            return ['date' => null, 'prices' => []];
        }
    }

    /**
     * @param  array<string, float>  $prices
     */
    private function lookupAvgPrice(array $prices, string $sku): float
    {
        $key = strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? '');
        if ($key !== '' && isset($prices[$key])) {
            return (float) $prices[$key];
        }
        $compact = str_replace(' ', '', $key);
        if ($compact !== '' && isset($prices[$compact])) {
            return (float) $prices[$compact];
        }

        return 0.0;
    }

}
