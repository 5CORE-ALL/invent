<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\MarketPlace\DepopController;
use App\Models\DepopSalesData;
use App\Models\ProductMaster;
use App\Services\DepopSheetSales;

class DepopSalesController extends Controller
{
    const MARGIN = 0.87; // fallback when marketplace_percentages has no Depop row

    public function index()
    {
        return view('sales.depop_sheet_data', [
            'marginPercent' => DepopController::marginPercent(),
        ]);
    }

    /**
     * Same rule as /depop/pricing (no ship):
     * PFT Each = (item price × marketplace Depop margin) − LP
     * PFT %   = PFT Each ÷ item price
     */
    public function getData(Request $request)
    {
        try {
            DepopSheetSales::ensureExportOnSheet();
            $rows = DepopSalesData::orderBy('sale_date', 'desc')->get();
            if ($rows->isEmpty()) {
                return response()->json([]);
            }

            $margin = DepopController::marginFactor();
            $pmBySku = ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get()
                ->keyBy(function ($pm) {
                    return strtoupper(trim((string) $pm->sku));
                });

            $data = [];
            foreach ($rows as $row) {
                $quantity = (int) $row->quantity ?: 1;
                if ($quantity < 1) {
                    $quantity = 1;
                }
                $unitPrice = (float) $row->item_price;
                $saleAmount = $unitPrice * $quantity;
                $skuKey = strtoupper(trim((string) ($row->sku_code ?? '')));
                $lp = $skuKey !== '' ? DepopController::extractLp($pmBySku->get($skuKey)) : 0.0;

                $pftEach = DepopController::unitProfit($unitPrice, $lp, $margin);
                $pftEachPct = $unitPrice > 0 ? ($pftEach / $unitPrice) * 100 : 0;
                $pft = $pftEach * $quantity;
                $cogs = $lp * $quantity;
                $roi = $lp > 0 ? ($pftEach / $lp) * 100 : 0;

                $data[] = [
                    'id' => $row->id,
                    'product_name' => $row->description ? mb_substr(str_replace(["\r", "\n"], ' ', $row->description), 0, 120, 'UTF-8') : '',
                    'size' => $row->size,
                    'sku' => $row->sku_code ?? '',
                    'quantity' => $quantity,
                    'price' => round($unitPrice, 2),
                    'sale_amount' => round($saleAmount, 2),
                    'sale_date' => $row->sale_date?->format('Y-m-d'),
                    'buyer' => $row->buyer,
                    'source' => match ($row->source ?? 'upload') {
                        'shopify' => 'Shopify (Fluf)',
                        'export' => 'Depop export',
                        default => 'Upload',
                    },
                    'lp' => round($lp, 2),
                    'ship' => 0,
                    'ship_cost' => 0,
                    'weight_act' => 0,
                    't_weight' => 0,
                    'cogs' => round($cogs, 2),
                    'pft_each' => round($pftEach, 2),
                    'pft_each_pct' => round($pftEachPct, 2),
                    't_pft' => round($pft, 2),
                    'roi' => round($roi, 0),
                    'margin' => round($margin * 100, 2),
                ];
            }
            return response()->json($data);
        } catch (\Exception $e) {
            Log::error('Depop Sales Data Error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Same figures the Depop sales badges paint. G PFT % stays one decimal.
     * Depop sales has no ship amount.
     *
     * @return array{l30: int, orders: int, qty: int, pft: int, cogs: int, gpft: string, groi: float}|null
     */
    public function dailySalesBadgeTotals(?string $startDate = null, ?string $endDate = null): ?array
    {
        // Active Channel L30 = rolling 30 days through Pacific yesterday (same window as
        // Y/L7 and the Depop charts). Summing every sheet row made L30 show all-time sales.
        $yesterday = \Illuminate\Support\Carbon::yesterday('America/Los_Angeles');
        $endDate = $endDate ?? $yesterday->toDateString();
        $startDate = $startDate ?? $yesterday->copy()->subDays(29)->toDateString();

        $response = $this->getData(request());
        if ($response->getStatusCode() >= 400) {
            return null;
        }
        $payload = $response->getData(true);
        if (! is_array($payload) || ! array_is_list($payload)) {
            return null;
        }

        $sales = 0.0;
        $pft = 0.0;
        $cogs = 0.0;
        $qty = 0;
        $kept = 0;
        foreach ($payload as $row) {
            if (! is_array($row)) {
                continue;
            }
            $saleDate = (string) ($row['sale_date'] ?? '');
            if ($saleDate === '' || $saleDate < $startDate || $saleDate > $endDate) {
                continue;
            }
            $kept++;
            $qty += (int) ($row['quantity'] ?? 0);
            $sales += (float) ($row['sale_amount'] ?? 0);
            $pft += (float) ($row['t_pft'] ?? 0);
            $cogs += (float) ($row['cogs'] ?? 0);
        }

        $gpft = $sales > 0 ? number_format(($pft / $sales) * 100, 1, '.', '') : '0';
        $groi = $cogs > 0 ? round(($pft / $cogs) * 100, 1) : 0.0;

        return [
            'l30' => (int) round($sales),
            'orders' => $kept,
            'qty' => $qty,
            'pft' => (int) round($pft),
            'cogs' => (int) round($cogs),
            'gpft' => $gpft,
            'groi' => $groi,
        ];
    }

    public function getColumnVisibility()
    {
        $visibility = Cache::get('depop_sheet_column_visibility', []);
        return response()->json($visibility);
    }

    public function saveColumnVisibility(Request $request)
    {
        $visibility = $request->input('visibility', []);
        Cache::put('depop_sheet_column_visibility', $visibility, now()->addYears(1));
        return response()->json(['success' => true]);
    }
}
