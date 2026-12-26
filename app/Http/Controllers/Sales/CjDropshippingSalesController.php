<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\CjSupplierOrder;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Services\CjSupplierOrderImportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class CjDropshippingSalesController extends Controller
{
    private const TZ = 'America/Los_Angeles';

    public function index()
    {
        $yesterday = Carbon::yesterday(self::TZ);
        $ready = Schema::hasTable('cj_supplier_orders');
        $uploadedAt = $ready ? CjSupplierOrder::query()->max('uploaded_at') : null;
        $orderCount = $ready ? CjSupplierOrder::query()->count() : 0;

        return view('sales.cjdropshipping_daily_sales_data', [
            'salesYesterday' => $this->salesForPacificDay($yesterday),
            'yesterdayLabel' => $yesterday->format('M j, Y'),
            'syncedAt' => $uploadedAt,
            'ordersReady' => $ready,
            'orderCount' => $orderCount,
        ]);
    }

    public function getData(Request $request): JsonResponse
    {
        $now = Carbon::now(self::TZ);
        $l30Start = $now->copy()->subDays(30)->startOfDay();
        $l60Start = $now->copy()->subDays(60)->startOfDay();
        $l60End = $now->copy()->subDays(30)->endOfDay();

        $l30 = $this->buildLineRows($this->ordersBetween($l30Start, null), 'L30');
        $l60Rows = $this->buildLineRows($this->ordersBetween($l60Start, $l30Start), 'L60');

        $l60SalesBySku = [];
        foreach ($l60Rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $l60SalesBySku[$sku] = ($l60SalesBySku[$sku] ?? 0) + (float) ($row['sale_amount'] ?? 0);
        }

        return response()->json([
            'data' => $l30,
            'l60_sales_by_sku' => $l60SalesBySku,
            'l60_sales_total' => array_sum($l60SalesBySku),
            'l60_range' => [
                'start' => $l60Start->toDateString(),
                'end' => $l60End->toDateString(),
                'display' => $l60Start->format('M d, Y').' – '.$l60End->format('M d, Y'),
            ],
        ]);
    }

    public function upload(Request $request, CjSupplierOrderImportService $import): RedirectResponse
    {
        $request->validate([
            'cj_file' => 'required|file|max:51200',
        ]);

        $result = $import->importFile($request->file('cj_file'));

        return redirect()
            ->route('cjdropshipping.daily.sales')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function getColumnVisibility(Request $request): JsonResponse
    {
        $defaultVisibility = [
            'order_id' => true,
            'asin' => true,
            'sku' => true,
            'title' => true,
            'quantity' => true,
            'sale_amount' => true,
            'price' => true,
            'order_date' => true,
            'status' => true,
            'lp' => true,
            'ship' => true,
            't_weight' => true,
            'ship_cost' => true,
            'cogs' => true,
            'pft_each' => true,
            'pft_each_pct' => true,
            'roi' => true,
        ];

        return response()->json(session('cjdropshipping_sales_column_visibility', $defaultVisibility));
    }

    public function saveColumnVisibility(Request $request): JsonResponse
    {
        session(['cjdropshipping_sales_column_visibility' => $request->input('visibility', [])]);

        return response()->json(['success' => true]);
    }

    private function salesForPacificDay(Carbon $day): float
    {
        $rows = $this->buildLineRows(
            $this->ordersBetween($day->copy()->startOfDay(), $day->copy()->addDay()->startOfDay()),
            'Y'
        );
        $sales = 0.0;
        foreach ($rows as $row) {
            $sales += (float) ($row['sale_amount'] ?? 0);
        }

        return round($sales, 2);
    }

    /**
     * @return \Illuminate\Support\Collection<int, CjSupplierOrder>
     */
    private function ordersBetween(Carbon $start, ?Carbon $end)
    {
        if (! Schema::hasTable('cj_supplier_orders')) {
            return collect();
        }

        $query = CjSupplierOrder::query()
            ->whereRaw('COALESCE(paid_at, created_at_source) >= ?', [$start->format('Y-m-d H:i:s')])
            ->orderByDesc('paid_at')
            ->orderByDesc('created_at_source');
        if ($end !== null) {
            $query->whereRaw('COALESCE(paid_at, created_at_source) < ?', [$end->format('Y-m-d H:i:s')]);
        }

        return $query->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CjSupplierOrder>  $orders
     * @return list<array<string, mixed>>
     */
    private function buildLineRows($orders, string $period): array
    {
        if ($orders->isEmpty()) {
            return [];
        }

        $margin = MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'CJ Dropshipping', 'CJdropshipping', 'CJ', 'Doba');
        [$slabService, $shipSlabRates] = EbaySalesController::shipSlabLookup();

        $skus = [];
        foreach ($orders as $order) {
            foreach ([$order->sku, $order->cj_sku] as $sku) {
                $sku = trim((string) $sku);
                if ($sku !== '') {
                    $skus[$sku] = true;
                }
            }
        }
        $productMasters = $skus === []
            ? collect()
            : ProductMaster::query()->whereIn('sku', array_keys($skus))->get()->keyBy('sku');

        $out = [];
        foreach ($orders as $order) {
            if ($this->isCancelled((string) ($order->status ?? ''))) {
                continue;
            }
            $saleAmount = (float) ($order->sale_amount ?? 0);
            $refund = (float) ($order->refund_amount ?? 0);
            if ($saleAmount > 0 && $refund > 0 && $refund + 0.001 >= $saleAmount) {
                continue;
            }

            $sku = trim((string) ($order->sku ?: $order->cj_sku));
            $quantity = max(1, (int) ($order->quantity ?? 1));
            if ($sku === '' && $saleAmount <= 0) {
                continue;
            }

            $pm = $productMasters[$sku] ?? $productMasters[trim((string) $order->cj_sku)] ?? null;
            $values = [];
            $lp = 0.0;
            $ship = 0.0;
            if ($pm) {
                $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                $values = is_array($values) ? $values : [];
                $lp = isset($values['lp']) ? (float) $values['lp'] : 0.0;
                $ship = isset($values['ship']) ? (float) $values['ship'] : 0.0;
            }

            $unitPrice = $quantity > 0 ? $saleAmount / $quantity : (float) ($order->item_price ?? 0);
            $weightAct = EbaySalesController::actWeightLb($values);
            $shipCost = $quantity > 0
                ? EbaySalesController::cogsShipForSku($slabService, $shipSlabRates, $sku, $values, $quantity, (string) ($pm?->parent ?? ''))
                : 0.0;
            $cogs = $lp * $quantity;
            $pft = ($saleAmount * $margin) - $cogs - $shipCost;
            $pftEach = $quantity > 0 ? $pft / $quantity : 0.0;
            $pftEachPct = $unitPrice > 0 ? ($pftEach / $unitPrice) * 100 : 0.0;
            $roi = $cogs > 0 ? ($pft / $cogs) * 100 : 0.0;
            $orderDate = $order->paid_at ?: $order->created_at_source;

            $out[] = [
                'order_id' => (string) $order->cj_order_number,
                'asin' => (string) ($order->cj_sku ?: $order->track_number),
                'sku' => $sku,
                'title' => (string) ($order->product_name ?? ''),
                'quantity' => $quantity,
                'sale_amount' => round($saleAmount, 2),
                'price' => round($unitPrice, 2),
                'total_amount' => round($saleAmount, 2),
                'currency' => 'USD',
                'order_date' => optional($orderDate)->format('Y-m-d H:i:s'),
                'status' => (string) ($order->status ?? ''),
                'order_type' => (string) ($order->store_type ?: 'cjdropshipping'),
                'period' => $period,
                'lp' => round($lp, 2),
                'ship' => round($ship, 2),
                't_weight' => round($weightAct * $quantity, 2),
                'ship_cost' => round($shipCost, 2),
                'cogs' => round($cogs, 2),
                'pft_each' => round($pftEach, 2),
                'pft_each_pct' => round($pftEachPct, 0),
                'pft' => round($pft, 2),
                'roi' => round($roi, 0),
            ];
        }

        return $out;
    }

    private function isCancelled(string $status): bool
    {
        $status = strtolower(trim($status));

        return in_array($status, ['cancelled', 'canceled', 'refunded', 'voided', 'closed'], true);
    }
}
