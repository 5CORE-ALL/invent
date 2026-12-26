<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\CjOrder;
use App\Models\CjVariant;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Services\CjDropshippingApiService;
use App\Services\MarketplaceManager\CjDropshippingOrderSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CjDropshippingSalesController extends Controller
{
    private const TZ = 'America/Los_Angeles';

    public function index()
    {
        $yesterday = Carbon::yesterday(self::TZ);
        $syncedAt = Schema::hasTable('cj_orders') ? CjOrder::query()->max('synced_at') : null;

        return view('sales.cjdropshipping_daily_sales_data', [
            'salesYesterday' => $this->salesForPacificDay($yesterday),
            'yesterdayLabel' => $yesterday->format('M j, Y'),
            'syncedAt' => $syncedAt,
            'ordersReady' => Schema::hasTable('cj_orders'),
            'apiConfigured' => app(CjDropshippingApiService::class)->isConfigured(),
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

    public function sync(Request $request, CjDropshippingOrderSyncService $sync): RedirectResponse
    {
        @set_time_limit(0);
        $result = $sync->sync(120);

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
     * @return \Illuminate\Support\Collection<int, CjOrder>
     */
    private function ordersBetween(Carbon $start, ?Carbon $end)
    {
        if (! Schema::hasTable('cj_orders')) {
            return collect();
        }

        $query = CjOrder::query()
            ->where('is_cj_native', true)
            ->where('source', 'cjdropshipping')
            ->where('store_created_at', '>=', $start)
            ->orderByDesc('store_created_at');
        if ($end !== null) {
            $query->where('store_created_at', '<', $end);
        }

        return $query->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CjOrder>  $orders
     * @return list<array<string, mixed>>
     */
    private function buildLineRows($orders, string $period): array
    {
        if ($orders->isEmpty()) {
            return [];
        }

        $shopifyByOrder = $this->shopifyLinesByOrder($orders->pluck('order_num')->filter()->unique()->values()->all());
        $variantBySku = $this->variantsBySku();
        $analyticsSku = $this->analyticsOurSkuByCjSku();
        $margin = MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'CJ Dropshipping', 'CJdropshipping', 'CJ', 'Doba');
        [$slabService, $shipSlabRates] = EbaySalesController::shipSlabLookup();

        $draft = [];
        foreach ($orders as $order) {
            if ($this->isCancelled((string) ($order->status ?? ''))) {
                continue;
            }
            $orderNum = trim((string) ($order->order_num ?? ''));
            $shopifyLines = $this->cjShopifyLines(
                $order,
                $shopifyByOrder[$orderNum] ?? [],
                $variantBySku,
                $analyticsSku
            );
            if ($shopifyLines !== []) {
                foreach ($shopifyLines as $line) {
                    if ($this->isCancelled((string) ($line['financial_status'] ?? ''))) {
                        continue;
                    }
                    $draft[] = $this->draftFromShopify($order, $line, $variantBySku, $analyticsSku, $period);
                }
                continue;
            }
            foreach ($this->cjProductLines($order) as $line) {
                $draft[] = $this->draftFromCj($order, $line, $variantBySku, $analyticsSku, $period);
            }
        }

        $skus = [];
        foreach ($draft as $row) {
            foreach ([$row['sku'], $row['catalog_sku']] as $sku) {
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
        foreach ($draft as $row) {
            $catalogSku = trim((string) ($row['catalog_sku'] ?: $row['sku']));
            if ($catalogSku === '' && (float) $row['sale_amount'] <= 0) {
                continue;
            }
            $pm = $productMasters[$catalogSku] ?? $productMasters[$row['sku']] ?? null;
            $values = [];
            $lp = 0.0;
            $ship = 0.0;
            if ($pm) {
                $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                $values = is_array($values) ? $values : [];
                $lp = isset($values['lp']) ? (float) $values['lp'] : 0.0;
                $ship = isset($values['ship']) ? (float) $values['ship'] : 0.0;
            }

            $quantity = (int) $row['quantity'];
            $saleAmount = (float) $row['sale_amount'];
            $unitPrice = $quantity > 0 ? $saleAmount / $quantity : (float) $row['price'];
            $weightAct = EbaySalesController::actWeightLb($values);
            $shipCost = $quantity > 0
                ? EbaySalesController::cogsShipForSku($slabService, $shipSlabRates, $catalogSku, $values, $quantity, (string) ($pm?->parent ?? ''))
                : 0.0;
            $cogs = $lp * $quantity;
            $pft = ($saleAmount * $margin) - $cogs - $shipCost;
            $pftEach = $quantity > 0 ? $pft / $quantity : 0.0;
            $pftEachPct = $unitPrice > 0 ? ($pftEach / $unitPrice) * 100 : 0.0;
            $roi = $cogs > 0 ? ($pft / $cogs) * 100 : 0.0;

            $out[] = [
                'order_id' => $row['order_id'],
                'asin' => $row['asin'],
                'sku' => $row['sku'],
                'title' => $row['title'],
                'quantity' => $quantity,
                'sale_amount' => round($saleAmount, 2),
                'price' => round($unitPrice, 2),
                'total_amount' => round($saleAmount, 2),
                'currency' => $row['currency'],
                'order_date' => $row['order_date'],
                'status' => $row['status'],
                'order_type' => $row['order_type'],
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

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, CjVariant>  $variantBySku
     * @param  array<string, string>  $analyticsSku
     * @return array<string, mixed>
     */
    private function draftFromShopify(CjOrder $order, array $line, array $variantBySku, array $analyticsSku, string $period): array
    {
        $shopSku = trim((string) ($line['sku'] ?? ''));
        $cjSku = trim((string) ($order->sku ?? ''));
        $mapped = $this->catalogSku($shopSku !== '' ? $shopSku : $cjSku, $variantBySku, $analyticsSku);
        $qty = max(1, (int) ($line['quantity'] ?? 1));
        $price = (float) ($line['price'] ?? 0);
        $sale = round($price * $qty, 2);

        return [
            'order_id' => (string) ($order->order_num ?: $order->cj_order_id ?: $order->order_id),
            'asin' => (string) ($order->cj_order_id ?: $order->order_id),
            'sku' => $mapped !== '' ? $mapped : ($shopSku !== '' ? $shopSku : $cjSku),
            'catalog_sku' => $mapped,
            'title' => (string) ($line['product_title'] ?? ''),
            'quantity' => $qty,
            'price' => $price,
            'sale_amount' => $sale,
            'currency' => (string) ($order->currency ?: 'USD'),
            'order_date' => optional($order->store_created_at)->format('Y-m-d H:i:s'),
            'status' => (string) ($line['financial_status'] ?: $order->status),
            'order_type' => (string) ($order->source ?: 'cjdropshipping'),
            'period' => $period,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, CjVariant>  $variantBySku
     * @param  array<string, string>  $analyticsSku
     * @return array<string, mixed>
     */
    private function draftFromCj(CjOrder $order, array $line, array $variantBySku, array $analyticsSku, string $period): array
    {
        $cjSku = trim((string) ($line['sku'] ?? $order->sku ?? ''));
        $mapped = $this->catalogSku($cjSku, $variantBySku, $analyticsSku);
        $qty = max(1, (int) ($line['quantity'] ?? 1));
        $price = (float) ($line['price'] ?? 0);
        $sale = (float) ($line['sale_amount'] ?? ($price * $qty));
        $variant = $variantBySku[strtoupper($cjSku)] ?? null;

        return [
            'order_id' => (string) ($order->order_num ?: $order->cj_order_id ?: $order->order_id),
            'asin' => (string) ($order->cj_order_id ?: $order->order_id),
            'sku' => $mapped !== '' ? $mapped : $cjSku,
            'catalog_sku' => $mapped,
            'title' => (string) ($variant?->product_name ?? ''),
            'quantity' => $qty,
            'price' => $price,
            'sale_amount' => $sale,
            'currency' => (string) ($order->currency ?: 'USD'),
            'order_date' => optional($order->store_created_at)->format('Y-m-d H:i:s'),
            'status' => (string) ($order->status ?? ''),
            'order_type' => (string) ($order->source ?: 'cjdropshipping'),
            'period' => $period,
        ];
    }

    /**
     * @return list<array{sku: string, quantity: int, price: float, sale_amount: float}>
     */
    private function cjProductLines(CjOrder $order): array
    {
        $products = is_array($order->products) ? $order->products : [];
        $lines = [];
        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            $sku = trim((string) ($product['sku'] ?? ''));
            $qty = (int) ($product['quantity'] ?? $product['qty'] ?? $product['productQty'] ?? 0);
            $price = is_numeric($product['originalPrice'] ?? null) ? (float) $product['originalPrice'] : 0.0;
            if ($qty <= 0) {
                $qty = 1;
            }
            $sale = $price > 0 ? round($price * $qty, 2) : 0.0;
            $lines[] = [
                'sku' => $sku,
                'quantity' => $qty,
                'price' => $price,
                'sale_amount' => $sale,
            ];
        }

        if ($lines === []) {
            $amount = (float) ($order->product_amount ?? 0);
            $lines[] = [
                'sku' => trim((string) ($order->sku ?? '')),
                'quantity' => 1,
                'price' => $amount,
                'sale_amount' => $amount,
            ];
        } elseif (count($lines) === 1) {
            $amount = (float) ($order->product_amount ?? 0);
            $price = (float) $lines[0]['price'];
            if ($price > 0 && $amount > 0) {
                $inferred = (int) round($amount / $price);
                if ($inferred >= 1) {
                    $lines[0]['quantity'] = $inferred;
                    $lines[0]['sale_amount'] = round($price * $inferred, 2);
                }
            } elseif ($lines[0]['sale_amount'] <= 0 && $amount > 0) {
                $lines[0]['sale_amount'] = $amount;
                $lines[0]['price'] = $lines[0]['quantity'] > 0 ? round($amount / $lines[0]['quantity'], 2) : $amount;
            }
            if ($lines[0]['sku'] === '') {
                $lines[0]['sku'] = trim((string) ($order->sku ?? ''));
            }
        }

        return $lines;
    }

    /**
     * Keep only the Shopify lines that belong to this CJ Dropshipping order.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, CjVariant>  $variantBySku
     * @param  array<string, string>  $analyticsSku
     * @return list<array<string, mixed>>
     */
    private function cjShopifyLines(CjOrder $order, array $lines, array $variantBySku, array $analyticsSku): array
    {
        if ($lines === []) {
            return [];
        }

        $cjSku = strtoupper(trim((string) ($order->sku ?? '')));
        $mapped = strtoupper($this->catalogSku((string) ($order->sku ?? ''), $variantBySku, $analyticsSku));
        $kept = [];
        foreach ($lines as $line) {
            $shopSku = strtoupper(trim((string) ($line['sku'] ?? '')));
            if ($shopSku === '') {
                continue;
            }
            $shopMapped = strtoupper($this->catalogSku((string) ($line['sku'] ?? ''), $variantBySku, $analyticsSku));
            if ($shopSku === $cjSku || $shopSku === $mapped || $shopMapped === $mapped || $shopMapped === $cjSku) {
                $kept[] = $line;
            }
        }

        return $kept;
    }

    /**
     * @param  list<string>  $orderNums
     * @return array<string, list<array<string, mixed>>>
     */
    private function shopifyLinesByOrder(array $orderNums): array
    {
        if ($orderNums === [] || ! Schema::hasTable('shopify_raw_orders')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($orderNums, 500) as $chunk) {
            $rows = DB::table('shopify_raw_orders')
                ->whereIn('order_number', $chunk)
                ->get(['order_number', 'sku', 'quantity', 'price', 'product_title', 'financial_status']);
            foreach ($rows as $row) {
                $key = trim((string) $row->order_number);
                $out[$key][] = [
                    'sku' => $row->sku,
                    'quantity' => $row->quantity,
                    'price' => $row->price,
                    'product_title' => $row->product_title,
                    'financial_status' => $row->financial_status,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, CjVariant>
     */
    private function variantsBySku(): array
    {
        if (! Schema::hasTable('cj_variants')) {
            return [];
        }

        $map = [];
        foreach (CjVariant::query()->get() as $variant) {
            foreach ([$variant->variant_sku, $variant->product_sku, $variant->our_sku] as $sku) {
                $key = strtoupper(trim((string) $sku));
                if ($key !== '') {
                    $map[$key] = $variant;
                }
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private function analyticsOurSkuByCjSku(): array
    {
        if (! Schema::hasTable('cj_analytics_uploads')) {
            return [];
        }

        $map = [];
        foreach (DB::table('cj_analytics_uploads')->get(['sku', 'sku_item_number']) as $row) {
            $cjSku = strtoupper(trim((string) ($row->sku ?? '')));
            $ourSku = trim((string) ($row->sku_item_number ?? ''));
            if ($cjSku !== '' && $ourSku !== '') {
                $map[$cjSku] = $ourSku;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, CjVariant>  $variantBySku
     * @param  array<string, string>  $analyticsSku
     */
    private function catalogSku(string $sku, array $variantBySku, array $analyticsSku = []): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return '';
        }
        $variant = $variantBySku[strtoupper($sku)] ?? null;
        $our = trim((string) ($variant?->our_sku ?? ''));
        if ($our !== '') {
            return $our;
        }
        $fromAnalytics = trim((string) ($analyticsSku[strtoupper($sku)] ?? ''));

        return $fromAnalytics !== '' ? $fromAnalytics : $sku;
    }

    private function isCancelled(string $status): bool
    {
        $status = strtolower(trim($status));

        return in_array($status, ['cancelled', 'canceled', 'refunded', 'voided'], true);
    }
}
