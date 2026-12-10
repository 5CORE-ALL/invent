<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Controller;
use App\Models\AmazonDataView;
use App\Models\MovementAnalysis;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class MovementAnalysisController extends Controller
{
    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }


    public function movementAnalysis(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        $response = $this->getViewMovementAnalysisData($request);
        $processedData = json_decode($response->getContent(), true);

        $groupedData = collect($processedData)->groupBy('parent')->map(fn($group) => $group->values());

        return view('product-master.movementAnalysis1', [
            'mode' => $mode,
            'demo' => $demo,
            'groupedDataJson' => $groupedData,
        ]);
    }


    /** Movement Analysis: simple Tabulator (image, parent, sku, INV, L30, Dil %). Data comes from getViewMovementAnalysisData. */
    public function movementAnalysisTable(Request $request)
    {
        return view('product-master.movement_analysis_table', [
            'mode' => $request->query('mode'),
            'demo' => $request->query('demo'),
        ]);
    }

    public function getViewMovementAnalysisData(Request $request)
    {
        $productData = ProductMaster::query()
            ->select('parent', 'sku', 'Values')
            ->orderBy('parent')
            ->orderBy('sku')
            ->get();

        $filteredData = $productData->filter(function ($item) {
            return trim((string) ($item->sku ?? '')) !== '';
        })->values();

        $skus = $filteredData->map(function ($item) {
            return trim((string) $item->sku);
        })->filter()->unique()->values()->all();

        $shopifyData = ShopifySku::mapByProductSkus($skus);

        $movementBySku = [];
        foreach (MovementAnalysis::all() as $row) {
            $skuKey = strtoupper(trim((string) ($row->sku ?? '')));
            if ($skuKey === '') {
                continue;
            }
            $movementBySku[$skuKey] = $row;
            $compact = str_replace(' ', '', $skuKey);
            if ($compact !== '' && ! isset($movementBySku[$compact])) {
                $movementBySku[$compact] = $row;
            }
        }

        $amzPriceBySku = [];
        // Standard price only (amazon_data_view.STANDARD_PRICE) — used for the "Std Prc $" inventory value.
        $stdPriceBySku = [];
        try {
            foreach (AmazonDataView::whereIn('sku', $skus)->get(['sku', 'value']) as $adv) {
                $val = is_array($adv->value)
                    ? $adv->value
                    : (json_decode((string) ($adv->value ?? ''), true) ?: []);
                $onlyStd = $val['STANDARD_PRICE'] ?? $val['standard_price'] ?? null;
                if (is_numeric($onlyStd) && (float) $onlyStd > 0) {
                    $sk = strtoupper(trim((string) $adv->sku));
                    if ($sk !== '') {
                        $stdPriceBySku[$sk] = (float) $onlyStd;
                        $stdPriceBySku[str_replace(' ', '', $sk)] = (float) $onlyStd;
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore missing amazon_data_view
        }
        // Amz $ uses the live Amazon price (amazon_datsheets.price), NOT the standard price,
        // so it differs from "Std Prc $". Fallback: price keys stored on amazon_data_view (never STANDARD_PRICE).
        try {
            foreach (DB::table('amazon_datsheets')->whereIn('sku', $skus)->whereNotNull('price')->get(['sku', 'price']) as $ar) {
                $k = strtoupper(trim((string) ($ar->sku ?? '')));
                if ($k === '' || ! is_numeric($ar->price) || (float) $ar->price <= 0) {
                    continue;
                }
                $amzPriceBySku[$k] = (float) $ar->price;
                $amzPriceBySku[str_replace(' ', '', $k)] = (float) $ar->price;
            }
        } catch (\Throwable $e) {
            // ignore missing amazon_datsheets
        }
        try {
            foreach (AmazonDataView::whereIn('sku', $skus)->get(['sku', 'value']) as $adv) {
                $k = strtoupper(trim((string) $adv->sku));
                if ($k === '' || isset($amzPriceBySku[$k])) {
                    continue;
                }
                $val = is_array($adv->value)
                    ? $adv->value
                    : (json_decode((string) ($adv->value ?? ''), true) ?: []);
                $live = $val['AMAZON_PRICE'] ?? $val['amazon_price'] ?? $val['price'] ?? null;
                if (! is_numeric($live) || (float) $live <= 0) {
                    continue;
                }
                $amzPriceBySku[$k] = (float) $live;
                $amzPriceBySku[str_replace(' ', '', $k)] = (float) $live;
            }
        } catch (\Throwable $e) {
            // ignore missing amazon_data_view
        }

        // MOQ = the same number /forecast.analysis shows (forecast approved qty, else product master).
        $forecastMoqBySku = \App\Services\ForecastMoqResolver::forSkus($skus);

        // Dil % as it really was DIL_HISTORY_DAYS days ago (exact Pacific date), from the daily SKU snapshots (30 Days History).
        $dilHistory = $this->dilHistoryBySku(self::DIL_HISTORY_DAYS);

        $processedData = $filteredData->map(function ($item) use ($shopifyData, $movementBySku, $amzPriceBySku, $stdPriceBySku, $forecastMoqBySku, $dilHistory) {
            $childSku = trim((string) ($item->sku ?? ''));
            $parent = trim((string) ($item->parent ?? ''));
            $item->sku = $childSku;
            $item->parent = $parent;

            $skuUpper = strtoupper(preg_replace('/\s+/', ' ', $childSku));
            $item->is_parent = str_contains($skuUpper, 'PARENT');

            if ($item->is_parent) {
                $item->INV = null;
                $item->L30 = null;
                $item->months = [];
                $item->total = null;
                $item->total_months = null;
                $item->monthly_average = null;
                $item->msl = null;
                $item->s_msl = null;
                $item->moq = null;
                $item->dil = null;
                $item->amz_price = 0;
                $item->amz_value = null;
                $item->std_price = 0;
                $item->std_value = null;
                $item->image = null;
                $item->lp = 0;
                $item->dil_7d = null;
                $item->dil_7d_date = $dilHistory['date'];
                $item->dil_7d_status = null;
                $item->inv_7d = null;
                $item->l30_7d = null;
                $item->proj_qty_7d = null;
                $item->proj_sales_7d = null;

                return $item;
            }

            $shopify = $shopifyData[$childSku] ?? null;
            $item->INV = $shopify ? (int) round((float) ($shopify->inv ?? 0)) : 0;
            $item->L30 = $shopify ? (int) round((float) ($shopify->quantity ?? 0)) : 0;
            $item->image = $shopify ? ($shopify->image_src ?? null) : null;

            $movementItem = $movementBySku[$skuUpper] ?? $movementBySku[str_replace(' ', '', $skuUpper)] ?? null;
            $months = [];
            foreach ((array) ($movementItem->months ?? []) as $month => $qty) {
                $months[$month] = (int) round((float) $qty);
            }
            $item->months = $months;
            $values = array_values($months);

            $total = (int) round(array_sum($values) + (float) ($item->L30 ?? 0));
            $total_months = count(array_filter($values));
            $monthly = $total_months > 0 ? (int) round($total / $total_months) : 0;

            $item->total = $total;
            $item->total_months = $total_months;
            $item->monthly_average = $monthly;
            $item->msl = $monthly * 4;
            $item->s_msl = isset($movementItem->s_msl) ? (int) round((float) $movementItem->s_msl) : 0;

            $rawValues = $item->Values ?? [];
            $valuesJson = is_array($rawValues)
                ? $rawValues
                : (json_decode((string) $rawValues, true) ?: []);
            $item->lp = (isset($valuesJson['lp']) && is_numeric($valuesJson['lp'])) ? (float) $valuesJson['lp'] : 0;
            $item->ship = (isset($valuesJson['ship']) && is_numeric($valuesJson['ship'])) ? (float) $valuesJson['ship'] : 0;
            $item->moq = $forecastMoqBySku[\App\Services\ForecastMoqResolver::normalizeSku($childSku)]
                ?? ((isset($valuesJson['moq']) && is_numeric($valuesJson['moq'])) ? (int) round((float) $valuesJson['moq']) : 0);

            $inv = (float) ($item->INV ?? 0);
            $l30 = (float) ($item->L30 ?? 0);
            $item->dil = ($inv > 0) ? round(($l30 / $inv) * 100, 2) : 0;
            $skuKey = strtoupper($childSku);
            $item->amz_price = $amzPriceBySku[$skuKey] ?? $amzPriceBySku[str_replace(' ', '', $skuKey)] ?? 0;
            $item->amz_value = (int) round($inv * (float) $item->amz_price);
            $item->std_price = $stdPriceBySku[$skuKey] ?? $stdPriceBySku[str_replace(' ', '', $skuKey)] ?? 0;
            $item->std_value = (int) round($inv * (float) $item->std_price);

            // Dil % 7 days ago (that day's own snapshot, never today's value) and the projection built on it:
            //   P Qty    = current INV x Dil% 7 days ago / 100        (units the stock would sell in 30 days at that pace)
            //   P Sales $ = Inv@SP x Dil% 7 days ago / 100            (same, valued at Std Prc)
            // A missing snapshot gives null, so the projection is null too: it never falls back to the current Dil %.
            $hist = $dilHistory['skus'][$skuKey] ?? $dilHistory['skus'][str_replace(' ', '', $skuKey)] ?? null;
            $item->dil_7d_date = $dilHistory['date'];
            $item->dil_7d_status = $hist['status'] ?? ($dilHistory['available'] ? 'no_snapshot' : 'unavailable');
            $item->dil_7d = $hist['dil'] ?? null;
            $item->inv_7d = $hist['inv'] ?? null;
            $item->l30_7d = $hist['l30'] ?? null;
            if ($item->dil_7d !== null) {
                $item->proj_qty_7d = round($inv * $item->dil_7d / 100, 2);
                $item->proj_sales_7d = round((float) $item->std_value * $item->dil_7d / 100, 2);
            } else {
                $item->proj_qty_7d = null;
                $item->proj_sales_7d = null;
            }

            return $item;
        })->values();

        $this->rememberMovementDilHistory($processedData);

        return response()->json($processedData);
    }

    /** How many days back the "Dil % 7D" column looks. */
    public const DIL_HISTORY_DAYS = 7;

    /**
     * Dil % per SKU on one exact past day, read from pricing_master_daily_snapshots_sku (the daily per-SKU
     * "30 Days History" the Master Analytics charts use). Read only.
     *
     * - The day is "today in America/Los_Angeles minus $daysAgo", the same calendar the snapshots are written in.
     * - Only that exact date counts. A SKU with no row that day is simply absent (status no_snapshot): no nearest-day
     *   guess and no use of today's live Dil %.
     * - Dil % is the stored dil_percent; if that cell is null it is rebuilt from the SAME row's overall_l30 / inventory.
     *   A day with no stock has no Dil % (status no_inv, dil null).
     *
     * @return array{date: string, available: bool, skus: array<string, array{dil: float|null, inv: int, l30: int, status: string}>}
     */
    private function dilHistoryBySku(int $daysAgo): array
    {
        $date = now('America/Los_Angeles')->subDays($daysAgo)->toDateString();
        $out = ['date' => $date, 'available' => false, 'skus' => []];

        try {
            if (! Schema::hasTable('pricing_master_daily_snapshots_sku')) {
                return $out;
            }
            $out['available'] = true;
            $hasDil = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'dil_percent');
            $cols = ['sku', 'inventory', 'overall_l30'];
            if ($hasDil) {
                $cols[] = 'dil_percent';
            }
            foreach (DB::table('pricing_master_daily_snapshots_sku')->where('snapshot_date', $date)->get($cols) as $r) {
                $key = strtoupper(preg_replace('/\s+/', ' ', trim((string) $r->sku)));
                if ($key === '') {
                    continue;
                }
                $inv = (int) ($r->inventory ?? 0);
                $l30 = (int) ($r->overall_l30 ?? 0);
                $dil = null;
                $status = 'ok';
                if ($inv <= 0) {
                    $status = 'no_inv';
                } elseif ($hasDil && $r->dil_percent !== null) {
                    $dil = round((float) $r->dil_percent, 2);
                } else {
                    $dil = round($l30 / $inv * 100, 2);
                }
                $row = ['dil' => $dil, 'inv' => $inv, 'l30' => $l30, 'status' => $status];
                $out['skus'][$key] = $row;
                $compact = str_replace(' ', '', $key);
                if ($compact !== $key && ! isset($out['skus'][$compact])) {
                    $out['skus'][$compact] = $row;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Movement Analysis: Dil history lookup failed: '.$e->getMessage());
            $out['available'] = false;
            $out['skus'] = [];
        }

        return $out;
    }

    /**
     * 30-day Dil % line for ONE SKU (the history dot on the Dil % 7D column). Read only.
     *
     * One point per Pacific day, today - (days - 1) .. today, from pricing_master_daily_snapshots_sku.
     * A day with no snapshot is returned as dil = null (source "missing"): never forward-filled or guessed.
     * A day with no stock has no Dil % (source "no_inv"). Today is the live Dil % passed by the page (source "live")
     * when given, otherwise today's snapshot if one exists.
     */
    public function skuDilHistory(Request $request)
    {
        $sku = preg_replace('/\s+/', ' ', trim((string) $request->query('sku', '')));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }
        // 7 / 30 / 60 / 90 days, or 0 = lifetime (capped at 365 days).
        $days = (int) $request->query('days', 30);
        $days = $days <= 0 ? 365 : max(7, min(365, $days));
        $tz = 'America/Los_Angeles';
        $today = now($tz)->startOfDay();
        $start = $today->copy()->subDays($days - 1);
        $marker = $today->copy()->subDays(self::DIL_HISTORY_DAYS)->toDateString();

        $snap = [];
        try {
            if (Schema::hasTable('pricing_master_daily_snapshots_sku')) {
                $hasDil = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'dil_percent');
                $cols = ['snapshot_date', 'inventory', 'overall_l30'];
                if ($hasDil) {
                    $cols[] = 'dil_percent';
                }
                $rows = DB::table('pricing_master_daily_snapshots_sku')
                    ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                    ->where('snapshot_date', '>=', $start->toDateString())
                    ->where('snapshot_date', '<=', $today->toDateString())
                    ->get($cols);
                foreach ($rows as $r) {
                    $snap[substr((string) $r->snapshot_date, 0, 10)] = $r;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Movement Analysis: SKU Dil history failed: '.$e->getMessage());
        }

        $live = $request->query('current');
        $live = ($live !== null && $live !== '' && is_numeric($live)) ? round((float) $live, 2) : null;

        $out = [];
        for ($d = $start->copy(); $d->lte($today); $d->addDay()) {
            $date = $d->toDateString();
            $row = ['date' => $date, 'label' => $d->format('M j'), 'dil' => null, 'inv' => null, 'l30' => null, 'source' => 'missing'];
            $r = $snap[$date] ?? null;
            if ($r !== null) {
                $inv = (int) ($r->inventory ?? 0);
                $l30 = (int) ($r->overall_l30 ?? 0);
                $row['inv'] = $inv;
                $row['l30'] = $l30;
                if ($inv <= 0) {
                    $row['source'] = 'no_inv';
                } else {
                    $row['dil'] = (isset($r->dil_percent) && $r->dil_percent !== null)
                        ? round((float) $r->dil_percent, 2)
                        : round($l30 / $inv * 100, 2);
                    $row['source'] = 'snapshot';
                }
            }
            if ($date === $today->toDateString() && $live !== null) {
                $row['dil'] = $live;
                $row['source'] = 'live';
            }
            $out[] = $row;
        }

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'days' => $days,
            'marker_date' => $marker,
            'data' => $out,
        ]);
    }

    public function movementDilHistory()
    {
        return response()->json([
            'count' => $this->movementDilHistoryRows('movement_analysis_dil_count_hist'),
            'amz' => $this->movementDilHistoryRows('movement_analysis_dil_amz_hist'),
            'lp' => $this->movementDilHistoryRows('movement_analysis_dil_lp_hist'),
            'std' => $this->movementDilHistoryRows('movement_analysis_dil_std_hist'),
        ]);
    }

    private function rememberMovementDilHistory($rows): void
    {
        $bands = ['0', '0.1-10', '10-25', '25-50', '50-100', 'gt-100'];
        $count = array_fill_keys($bands, 0);
        $amz = array_fill_keys($bands, 0);
        $lp = array_fill_keys($bands, 0);
        $std = array_fill_keys($bands, 0);

        foreach ($rows as $item) {
            $sku = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($item->sku ?? ''))));
            if ($sku === '' || str_contains($sku, 'PARENT') || ! empty($item->is_parent)) {
                continue;
            }
            $inv = (float) ($item->INV ?? 0);
            if ($inv <= 0) {
                continue;
            }
            $band = $this->movementDilBand((float) ($item->dil ?? 0));
            $count[$band]++;
            $amz[$band] += (float) ($item->amz_value ?? 0);
            $std[$band] += (float) ($item->std_value ?? 0);
            $lpPrice = (float) ($item->lp ?? 0);
            if ($lpPrice > 0) {
                $lp[$band] += $inv * $lpPrice;
            }
        }

        $today = now('America/Los_Angeles')->toDateString();
        foreach ([
            'movement_analysis_dil_count_hist' => $count,
            'movement_analysis_dil_amz_hist' => $amz,
            'movement_analysis_dil_lp_hist' => $lp,
            'movement_analysis_dil_std_hist' => $std,
        ] as $key => $day) {
            $hist = Cache::get($key, []);
            if (! is_array($hist)) {
                $hist = [];
            }
            $hist[$today] = $day;
            ksort($hist);
            $dates = array_keys($hist);
            while (count($dates) > 90) {
                unset($hist[$dates[0]]);
                array_shift($dates);
            }
            Cache::put($key, $hist, now()->addDays(120));
        }
    }

    private function movementDilBand(float $dil): string
    {
        if (round($dil, 2) == 0.0) {
            return '0';
        }
        if ($dil > 100) {
            return 'gt-100';
        }
        if ($dil >= 50) {
            return '50-100';
        }
        if ($dil > 25) {
            return '25-50';
        }

        if ($dil > 10) {
            return '10-25';
        }

        return '0.1-10';
    }

    private function movementDilHistoryRows(string $cacheKey): array
    {
        $hist = Cache::get($cacheKey, []);
        if (! is_array($hist)) {
            return [];
        }
        $out = [];
        foreach ($hist as $date => $row) {
            if (! is_array($row)) {
                continue;
            }
            $date = (string) $date;
            $out[] = array_merge($row, [
                'date' => $date,
                'label' => strlen($date) >= 10 ? substr($date, 5) : $date,
            ]);
        }

        return $out;
    }


    public function updateSmsl(Request $request)
    {

        $sku = $request->input('sku');
        $parent = $request->input('parent');
        $column = $request->input('column');
        $value = $request->input('value');

        $allowedColumns = ['s_msl']; 

        if (!in_array($column, $allowedColumns)) {
            return response()->json(['success' => false, 'message' => 'Invalid column']);
        }

        $item = MovementAnalysis::where('sku', $sku)->where('parent', $parent)->first();

        if ($item) {
            $item->{$column} = $value;
            $item->save();

            return response()->json(['success' => true, 'message' => 'Updated successfully']);
        }

        return response()->json(['success' => false, 'message' => 'Item not found']);
    }

    // public function saveMonthlySales()
    // {
    //     $url = 'https://script.google.com/macros/s/AKfycbzyHUVly3lAaGqxz62xE1-PY6jrcIZJacRZ0Pips1CcWu0R3ro8CaewvPgzXREQDFv6DA/exec';

    //     try {
    //         $response = Http::get($url);
    //         $items = $response->json();

    //         foreach ($items as $item) {
    //             $parent = trim($item['Parent'] ?? '');
    //             $sku = trim($item['(Child) sku'] ?? '');
    //             if (empty($parent) || empty($sku)) continue;

    //             // Extract months (assuming: Jan, Feb, Mar, ..., Dec)
    //             $monthlyKeys = ['jan', 'feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    //             $newMonths = [];

    //             foreach ($monthlyKeys as $month) {
    //                 if (isset($item[$month])) {
    //                     $newMonths[$month] = (int) $item[$month];
    //                 }
    //             }

    //             // ✅ Update or Insert into movement_analysis
    //             $existing = DB::table('movement_analysis')
    //                 ->where('parent', $parent)
    //                 ->where('sku', $sku)
    //                 ->first();

    //             if ($existing) {
    //                 $existingMonths = json_decode($existing->months ?? '{}', true);
    //                 $mergedMonths = array_merge($existingMonths, $newMonths); // prefer new data

    //                 DB::table('movement_analysis')
    //                     ->where('parent', $parent)
    //                     ->where('sku', $sku)
    //                     ->update([
    //                         'months' => json_encode($mergedMonths),
    //                     ]);
    //             } else {
    //                 DB::table('movement_analysis')->insert([
    //                     'parent' => $parent,
    //                     'sku' => $sku,
    //                     'months' => json_encode($newMonths),
    //                 ]);
    //             }
    //         }

    //         return response()->json(['message' => 'Movement data saved/updated successfully.']);
    //     } catch (\Exception $e) {
    //         return response()->json(['error' => $e->getMessage()], 500);
    //     }
    // }



}
