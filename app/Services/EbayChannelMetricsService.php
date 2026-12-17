<?php

namespace App\Services;

use App\Models\ChannelMaster;
use App\Models\Ebay1OrderMetric;
use App\Models\Ebay2Order;
use App\Models\Ebay2OrderMetric;
use App\Models\Ebay3DailyData;
use App\Models\Ebay3OrderMetric;
use App\Models\EbayOrder;
use App\Models\MarketplaceDailyMetric;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Shared eBay 1 / 2 / 3 metrics for:
 * - app:update-marketplace-daily-metrics (marketplace_daily_metrics)
 * - ChannelMasterController (getEbay*ChannelData + fast-path overlay)
 *
 * Order windows match app:fetch-ebay-orders / app:fetch-ebay2-orders / ebay3:daily (period l30 / l60, Pacific).
 */
class EbayChannelMetricsService
{
    public const TZ = 'America/Los_Angeles';

    public static function applyActiveOrderFilter(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED');
        });
    }

    /**
     * Exclude cancelled eBay 3 rows (ebay3_daily_data).
     */
    public static function applyActiveEbay3OrderFilter(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('order_fulfillment_status')
                    ->orWhere('order_fulfillment_status', '!=', 'CANCELLED');
            })
            ->where(function ($q) {
                $q->whereNull('cancel_status')
                    ->orWhereRaw('UPPER(cancel_status) NOT LIKE ?', ['%CANCEL%']);
            });
    }

    public static function percentageDecimal(int $which): float
    {
        if ($which === 1) {
            $pct = ChannelMaster::where('channel', 'eBay')->value('channel_percentage') ?? 85;
        } elseif ($which === 2) {
            $pct = ChannelMaster::where('channel', 'EbayTwo')->value('channel_percentage') ?? 85;
        } else {
            $m = MarketplacePercentage::where('marketplace', 'EbayThree')->first();
            $pct = $m ? $m->percentage : 85;
        }

        return ((float) $pct) / 100;
    }

    public static function latestDailyMetrics(string $metricsChannel): ?MarketplaceDailyMetric
    {
        return MarketplaceDailyMetric::where('channel', $metricsChannel)->latest('date')->first();
    }

    /**
     * 30 complete Pacific days ending yesterday (same clock as Y / L7).
     *
     * @return array{0: string, 1: string} [fromYmd, toYmd]
     */
    public static function l30PacificRange(): array
    {
        $end = Carbon::yesterday(self::TZ)->toDateString();
        $start = Carbon::yesterday(self::TZ)->subDays(29)->toDateString();

        return [$start, $end];
    }

    /**
     * Completed L30 orders for the live overlay / sales pages.
     * eBay 1/2: unique payloads from ebay{1,2}_order_metrics (fallback ebay{1,2}_orders).
     *
     * @return list<array{order_id: string, sale: float, raw: array<string, mixed>}>
     */
    public static function l30CompletedOrders(int $which): array
    {
        [$start, $end] = self::l30PacificRange();
        $payloads = ($which === 1 || $which === 2)
            ? self::loadEbayOrderPayloads($which, $start, $end)
            : [];

        $out = [];
        foreach ($payloads as $oid => $raw) {
            $sale = self::ebayPayloadSaleIfInPacificRange($raw, $start, $end);
            if ($sale === null) {
                continue;
            }
            $out[] = [
                'order_id' => (string) $oid,
                'sale' => $sale,
                'raw' => $raw,
            ];
        }

        return $out;
    }

    /**
     * Rolling L30 sales through Pacific yesterday (same clock as Y / L7).
     * marketplace_daily_metrics can freeze when the daily-metrics job stalls.
     */
    public static function liveL30Sales(int $which): ?float
    {
        if ($which === 1 || $which === 2) {
            try {
                $total = 0.0;
                foreach (self::l30CompletedOrders($which) as $order) {
                    $total += $order['sale'];
                }

                return round($total, 2);
            } catch (\Throwable $e) {
                Log::warning("EbayChannelMetricsService::liveL30Sales({$which}) failed: ".$e->getMessage());

                return null;
            }
        }

        [$start, $end] = self::l30PacificRange();

        return self::sumSalesForPacificDates($which, $start, $end);
    }

    /**
     * eBay 2 OPEN BOX / USED → base SKU for ProductMaster (matches UpdateMarketplaceDailyMetrics).
     */
    public static function normalizeEbay2LookupSku(string $sku): string
    {
        if (stripos($sku, 'OPEN BOX') !== false) {
            return trim(str_ireplace('OPEN BOX', '', $sku));
        }
        if (stripos($sku, 'USED') !== false) {
            return trim(str_ireplace('USED', '', $sku));
        }

        return $sku;
    }

    /**
     * @return array<string, ProductMaster>
     */
    private static function productMastersForEbay2Skus(iterable $orders): array
    {
        $skus = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if (! $item->sku) {
                    continue;
                }
                $skus[] = self::normalizeEbay2LookupSku($item->sku);
            }
        }
        $skus = array_unique($skus);
        if ($skus === []) {
            return [];
        }

        $skuLowerMap = [];
        foreach ($skus as $sku) {
            $skuLowerMap[strtolower($sku)] = $sku;
        }

        $raw = ProductMaster::whereRaw(
            'LOWER(sku) IN ('.implode(',', array_fill(0, count($skuLowerMap), '?')).')',
            array_keys($skuLowerMap)
        )->get();

        $productMasters = [];
        foreach ($raw as $pm) {
            $pmSkuLower = strtolower($pm->sku);
            if (isset($skuLowerMap[$pmSkuLower])) {
                $productMasters[$skuLowerMap[$pmSkuLower]] = $pm;
            }
        }

        return $productMasters;
    }

    /**
     * L60 from ebay_orders / ebay2_orders (period = l60 after fetch command).
     *
     * @return array{sales: float, orders: int, total_profit: float, total_cogs: float}
     */
    public static function summarizeL60Orders(int $which): array
    {
        if ($which === 1) {
            $query = EbayOrder::with('items')->where('period', 'l60');
        } else {
            $query = Ebay2Order::with('items')->where('period', 'l60');
        }

        $orders = self::applyActiveOrderFilter($query)->get();
        $percentageDecimal = self::percentageDecimal($which);

        $productMasters = $which === 2
            ? self::productMastersForEbay2Skus($orders)
            : ProductMaster::all()->keyBy(fn ($item) => strtoupper($item->sku));

        $ordersCount = 0;
        $sales = 0.0;
        $totalProfit = 0.0;
        $totalCogs = 0.0;

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if (! $item->sku || $item->sku === '') {
                    continue;
                }

                $ordersCount++;
                $quantity = (int) ($item->quantity ?? 1);
                $price = (float) ($item->price ?? 0);
                $sales += $price;

                $unitPrice = $quantity > 0 ? $price / $quantity : 0;
                $lookupSku = $which === 2
                    ? self::normalizeEbay2LookupSku($item->sku)
                    : $item->sku;
                $sku = strtoupper($lookupSku);
                $lp = 0.0;
                $ship = 0.0;

                $pm = $which === 2 ? ($productMasters[$lookupSku] ?? null) : ($productMasters[$sku] ?? null);

                if ($pm) {
                    $values = is_array($pm->Values) ? $pm->Values :
                        (is_string($pm->Values) ? json_decode($pm->Values, true) : []);

                    foreach ($values as $k => $v) {
                        if (strtolower($k) === 'lp') {
                            $lp = (float) $v;
                            break;
                        }
                    }
                    if ($lp === 0.0 && isset($pm->lp)) {
                        $lp = (float) $pm->lp;
                    }

                    $ship = isset($values['ship']) ? (float) $values['ship'] : (isset($pm->ship) ? (float) $pm->ship : 0.0);
                }

                $totalCogs += $lp * $quantity;
                $shipCost = $ship;
                $pftEach = ($unitPrice * $percentageDecimal) - $lp - $shipCost;
                $totalProfit += $pftEach * $quantity;
            }
        }

        return [
            'sales' => $sales,
            'orders' => $ordersCount,
            'total_profit' => $totalProfit,
            'total_cogs' => $totalCogs,
        ];
    }

    /**
     * eBay 3 L60 — period = l60 from ebay3:daily --days=60 (same revenue rules as calculateEbay3Metrics).
     *
     * @return array{sales: float, orders: int, total_profit: float, total_cogs: float}
     */
    public static function summarizeEbay3L60(): array
    {
        $percentageDecimal = self::percentageDecimal(3);

        $rows = self::applyActiveEbay3OrderFilter(
            DB::table('ebay3_daily_data')
                ->where('period', 'l60')
                ->where('quantity', '>', 0)
        )->get();

        $productMasters = ProductMaster::all()->keyBy(fn ($item) => strtoupper($item->sku));

        $uniqueOrders = [];
        $ordersCount = 0;
        $sales = 0.0;
        $totalProfit = 0.0;
        $totalCogs = 0.0;

        foreach ($rows as $order) {
            if ($order->order_id && ! in_array($order->order_id, $uniqueOrders, true)) {
                $uniqueOrders[] = $order->order_id;
                $ordersCount++;
            }

            $sku = strtoupper($order->sku ?? '');
            if ($sku === '') {
                continue;
            }

            $quantity = (int) ($order->quantity ?? 1);
            $lineItemTotal = (float) ($order->unit_price ?? 0);
            $perUnitPrice = $quantity > 0 ? $lineItemTotal / $quantity : 0;

            $sales += $lineItemTotal;

            $lp = 0.0;
            $ship = 0.0;
            $weightAct = 0.0;
            if (isset($productMasters[$sku])) {
                $pm = $productMasters[$sku];
                $values = is_array($pm->Values) ? $pm->Values :
                    (is_string($pm->Values) ? json_decode($pm->Values, true) : []);

                foreach ($values as $k => $v) {
                    if (strtolower($k) === 'lp') {
                        $lp = (float) $v;
                        break;
                    }
                }
                if ($lp === 0.0 && isset($pm->lp)) {
                    $lp = (float) $pm->lp;
                }

                $ship = isset($values['ship']) ? (float) $values['ship'] : (isset($pm->ship) ? (float) $pm->ship : 0.0);
                if (isset($values['wt_act'])) {
                    $weightAct = (float) $values['wt_act'];
                }
            }

            $tWeight = $weightAct * $quantity;
            if ($quantity === 1) {
                $shipCost = $ship;
            } elseif ($quantity > 1 && $tWeight < 20) {
                $shipCost = $ship / $quantity;
            } else {
                $shipCost = $ship;
            }

            $totalCogs += $lp * $quantity;
            $pftEach = ($perUnitPrice * $percentageDecimal) - $lp - $shipCost;
            $totalProfit += $pftEach * $quantity;
        }

        return [
            'sales' => $sales,
            'orders' => $ordersCount,
            'total_profit' => $totalProfit,
            'total_cogs' => $totalCogs,
        ];
    }

    /**
     * L30 line metrics for ebay3_daily_data (used by update-marketplace-daily-metrics).
     *
     * @return array{total_orders: int, total_quantity: int, total_revenue: float, total_cogs: float, total_pft: float, total_weighted_price: float, total_quantity_for_price: int}|null
     */
    public static function summarizeEbay3L30Lines(): ?array
    {
        $rows = self::applyActiveEbay3OrderFilter(
            DB::table('ebay3_daily_data')->where('period', 'l30')
        )->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $percentageDecimal = self::percentageDecimal(3);
        $productMasters = ProductMaster::all()->keyBy(fn ($item) => strtoupper($item->sku));

        $totalOrders = 0;
        $totalQuantity = 0;
        $totalRevenue = 0.0;
        $totalCogs = 0.0;
        $totalPft = 0.0;
        $totalWeightedPrice = 0.0;
        $totalQuantityForPrice = 0;

        foreach ($rows as $order) {
            $sku = strtoupper($order->sku ?? '');
            if ($sku === '') {
                continue;
            }

            $totalOrders++;
            $quantity = (int) ($order->quantity ?? 1);
            $lineItemTotal = (float) ($order->unit_price ?? 0);
            $perUnitPrice = $quantity > 0 ? $lineItemTotal / $quantity : 0;

            $totalQuantity += $quantity;
            $totalRevenue += $lineItemTotal;

            if ($quantity > 0 && $perUnitPrice > 0) {
                $totalWeightedPrice += $perUnitPrice * $quantity;
                $totalQuantityForPrice += $quantity;
            }

            $lp = 0.0;
            $ship = 0.0;
            $weightAct = 0.0;
            if (isset($productMasters[$sku])) {
                $pm = $productMasters[$sku];
                $values = is_array($pm->Values) ? $pm->Values :
                    (is_string($pm->Values) ? json_decode($pm->Values, true) : []);

                foreach ($values as $k => $v) {
                    if (strtolower($k) === 'lp') {
                        $lp = (float) $v;
                        break;
                    }
                }
                if ($lp === 0.0 && isset($pm->lp)) {
                    $lp = (float) $pm->lp;
                }

                $ship = isset($values['ship']) ? (float) $values['ship'] : (isset($pm->ship) ? (float) $pm->ship : 0.0);
                if (isset($values['wt_act'])) {
                    $weightAct = (float) $values['wt_act'];
                }
            }

            $tWeight = $weightAct * $quantity;
            if ($quantity === 1) {
                $shipCost = $ship;
            } elseif ($quantity > 1 && $tWeight < 20) {
                $shipCost = $ship / $quantity;
            } else {
                $shipCost = $ship;
            }

            $totalCogs += $lp * $quantity;
            $pftEach = ($perUnitPrice * $percentageDecimal) - $lp - $shipCost;
            $totalPft += $pftEach * $quantity;
        }

        return [
            'total_orders' => $totalOrders,
            'total_quantity' => $totalQuantity,
            'total_revenue' => $totalRevenue,
            'total_cogs' => $totalCogs,
            'total_pft' => $totalPft,
            'total_weighted_price' => $totalWeightedPrice,
            'total_quantity_for_price' => $totalQuantityForPrice,
        ];
    }

    /**
     * Live L30 + L60 summary for all-marketplace-master fast overlay.
     *
     * @return array{l30_sales: float, l30_orders: int, qty: int, l60_sales: float, l60_orders: int, l60_profit: float, l60_cogs: float}|null
     */
    public static function liveChannelSummary(int $which): ?array
    {
        $metricsChannel = match ($which) {
            1 => 'eBay',
            2 => 'eBay 2',
            default => 'eBay 3',
        };

        $metrics = self::latestDailyMetrics($metricsChannel);
        if (! $metrics) {
            return null;
        }

        $l60 = $which === 3 ? self::summarizeEbay3L60() : self::summarizeL60Orders($which);
        $liveL30 = self::liveL30Sales($which);

        return [
            'l30_sales' => $liveL30 !== null ? $liveL30 : (float) ($metrics->total_sales ?? 0),
            'l30_orders' => (int) ($metrics->total_orders ?? 0),
            'qty' => (int) ($metrics->total_quantity ?? 0),
            'l60_sales' => (float) $l60['sales'],
            'l60_orders' => (int) $l60['orders'],
            'l60_profit' => (float) $l60['total_profit'],
            'l60_cogs' => (float) $l60['total_cogs'],
        ];
    }

    /**
     * Pacific-yesterday sales. eBay 1/2/3 prefer ebay{1,2,3}_order_metrics (synced
     * every 30 min) so a missed ebay3:daily / fetch-ebay-orders run cannot zero Y Sales.
     */
    public static function computeYSales(int $which): ?float
    {
        $yesterday = Carbon::yesterday(self::TZ)->toDateString();

        return self::sumSalesForPacificDates($which, $yesterday, $yesterday);
    }

    /**
     * Seven Pacific days ending yesterday — same order-total rules as computeYSales().
     */
    public static function computeL7Sales(int $which): ?float
    {
        $end = Carbon::yesterday(self::TZ)->toDateString();
        $start = Carbon::yesterday(self::TZ)->subDays(6)->toDateString();

        return self::sumSalesForPacificDates($which, $start, $end);
    }

    /**
     * @return float|null null only when the source tables are missing / unreadable
     */
    public static function sumSalesForPacificDates(int $which, string $fromYmd, string $toYmd): ?float
    {
        try {
            if ($which === 3) {
                $fromMetrics = self::sumEbay3SalesFromOrderMetrics($fromYmd, $toYmd);
                if ($fromMetrics !== null) {
                    return $fromMetrics;
                }

                return self::sumEbay3SalesForPacificDates($fromYmd, $toYmd);
            }

            if ($which !== 1 && $which !== 2) {
                return null;
            }

            $payloads = self::loadEbayOrderPayloads($which, $fromYmd, $toYmd);
            $total = 0.0;
            foreach ($payloads as $raw) {
                $sale = self::ebayPayloadSaleIfInPacificRange($raw, $fromYmd, $toYmd);
                if ($sale !== null) {
                    $total += $sale;
                }
            }

            return round($total, 2);
        } catch (\Throwable $e) {
            Log::warning("EbayChannelMetricsService::sumSalesForPacificDates({$which}) failed: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Same order-total rules as sumSalesForPacificDates(), but the calendar day
     * is taken in $tz (used by All Marketplace Today Sales — Eastern midnight).
     */
    public static function sumSalesForTimezoneDates(int $which, string $fromYmd, string $toYmd, string $tz): ?float
    {
        try {
            if ($which === 3) {
                $fromMetrics = self::sumEbay3SalesFromOrderMetricsForTimezone($fromYmd, $toYmd, $tz);
                if ($fromMetrics !== null) {
                    return $fromMetrics;
                }

                return self::sumEbay3SalesForTimezoneDates($fromYmd, $toYmd, $tz);
            }

            if ($which !== 1 && $which !== 2) {
                return null;
            }

            $payloads = self::loadEbayOrderPayloadsForTimezone($which, $fromYmd, $toYmd, $tz);
            $total = 0.0;
            foreach ($payloads as $raw) {
                $sale = self::ebayPayloadSaleIfInTimezoneRange($raw, $fromYmd, $toYmd, $tz);
                if ($sale !== null) {
                    $total += $sale;
                }
            }

            return round($total, 2);
        } catch (\Throwable $e) {
            Log::warning("EbayChannelMetricsService::sumSalesForTimezoneDates({$which}) failed: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Fulfillment payloads for a Pacific date range. Same source as Y Sales:
     * the 30-minute order-metrics sync, then ebay_orders.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function orderPayloadsBetween(int $which, string $fromYmd, string $toYmd): array
    {
        if ($which === 3) {
            return self::loadEbay3OrderPayloads($fromYmd, $toYmd);
        }
        if ($which !== 1 && $which !== 2) {
            return [];
        }

        return self::loadEbayOrderPayloads($which, $fromYmd, $toYmd);
    }

    /**
     * One raw Fulfillment-API order per order_id. Live metrics first, then ebay_orders.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function loadEbayOrderPayloads(int $which, string $fromYmd, string $toYmd): array
    {
        $padFrom = Carbon::parse($fromYmd, self::TZ)->subDay()->startOfDay();
        $padTo = Carbon::parse($toYmd, self::TZ)->addDay()->endOfDay();

        $byOrder = [];
        $metricsModel = $which === 1 ? Ebay1OrderMetric::class : Ebay2OrderMetric::class;
        $metricsTable = $which === 1 ? 'ebay1_order_metrics' : 'ebay2_order_metrics';

        if (Schema::hasTable($metricsTable)) {
            $rows = $metricsModel::query()
                ->whereBetween('order_date', [$padFrom, $padTo])
                ->whereNotNull('raw_payload')
                ->get(['order_id', 'raw_payload']);

            foreach ($rows as $row) {
                $oid = trim((string) $row->order_id);
                if ($oid === '' || isset($byOrder[$oid])) {
                    continue;
                }
                $raw = is_array($row->raw_payload)
                    ? $row->raw_payload
                    : json_decode((string) $row->raw_payload, true);
                if (is_array($raw)) {
                    $byOrder[$oid] = $raw;
                }
            }
        }

        if ($byOrder !== []) {
            return $byOrder;
        }

        $orderModel = $which === 1 ? EbayOrder::class : Ebay2Order::class;
        $orderTable = $which === 1 ? 'ebay_orders' : 'ebay2_orders';
        if (! Schema::hasTable($orderTable)) {
            return [];
        }

        $orders = $orderModel::query()
            ->whereIn('period', ['l30', 'l60'])
            ->whereBetween('order_date', [$padFrom, $padTo])
            ->get(['ebay_order_id', 'order_date', 'raw_data']);

        foreach ($orders as $order) {
            $oid = trim((string) $order->ebay_order_id);
            if ($oid === '' || isset($byOrder[$oid])) {
                continue;
            }
            $raw = is_array($order->raw_data)
                ? $order->raw_data
                : json_decode((string) $order->raw_data, true);
            if (is_array($raw)) {
                $byOrder[$oid] = $raw;
            }
        }

        return $byOrder;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private static function ebayPayloadSaleIfInPacificRange(array $raw, string $fromYmd, string $toYmd): ?float
    {
        $cs = $raw['cancelStatus']['cancelState'] ?? '';
        $ps = $raw['orderPaymentStatus'] ?? '';
        if ($cs === 'CANCELED' || $ps === 'FULLY_REFUNDED') {
            return null;
        }

        $created = $raw['creationDate'] ?? null;
        if (! $created) {
            return null;
        }

        $day = Carbon::parse($created)->setTimezone(self::TZ)->toDateString();
        if ($day < $fromYmd || $day > $toYmd) {
            return null;
        }

        $base = (float) ($raw['pricingSummary']['total']['value'] ?? 0);
        $car = 0.0;
        foreach (($raw['lineItems'] ?? []) as $li) {
            if (! is_array($li)) {
                continue;
            }
            foreach (($li['ebayCollectAndRemitTaxes'] ?? []) as $t) {
                $car += (float) ($t['amount']['value'] ?? 0);
            }
        }

        return round($base + $car, 2);
    }

    /**
     * Live eBay 3 Y / L7 / L30 from ebay3_order_metrics (30-min MM sync).
     * ebay3_daily_data is only refreshed by ebay3:daily at 19:40 IST and can
     * miss Pacific yesterday, which zeros /all-marketplace-master Y Sales.
     */
    private static function sumEbay3SalesFromOrderMetrics(string $fromYmd, string $toYmd): ?float
    {
        $payloads = self::loadEbay3OrderPayloads($fromYmd, $toYmd);
        if ($payloads === []) {
            return null;
        }

        $total = 0.0;
        foreach ($payloads as $raw) {
            $sale = self::ebayPayloadSaleIfInPacificRange($raw, $fromYmd, $toYmd);
            if ($sale !== null) {
                $total += $sale;
            }
        }

        return round($total, 2);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function loadEbay3OrderPayloads(string $fromYmd, string $toYmd): array
    {
        if (! Schema::hasTable('ebay3_order_metrics')) {
            return [];
        }

        $padFrom = Carbon::parse($fromYmd, self::TZ)->subDay()->startOfDay();
        $padTo = Carbon::parse($toYmd, self::TZ)->addDay()->endOfDay();
        $byOrder = [];

        $rows = Ebay3OrderMetric::query()
            ->whereBetween('order_date', [$padFrom, $padTo])
            ->whereNotNull('raw_payload')
            ->get(['order_id', 'raw_payload']);

        foreach ($rows as $row) {
            $oid = trim((string) $row->order_id);
            if ($oid === '' || isset($byOrder[$oid])) {
                continue;
            }
            $raw = is_array($row->raw_payload)
                ? $row->raw_payload
                : json_decode((string) $row->raw_payload, true);
            if (is_array($raw)) {
                $byOrder[$oid] = $raw;
            }
        }

        return $byOrder;
    }

    private static function sumEbay3SalesFromOrderMetricsForTimezone(string $fromYmd, string $toYmd, string $tz): ?float
    {
        if (! Schema::hasTable('ebay3_order_metrics')) {
            return null;
        }

        $padFrom = Carbon::parse($fromYmd, $tz)->subDay()->startOfDay();
        $padTo = Carbon::parse($toYmd, $tz)->addDay()->endOfDay();
        $byOrder = [];

        $rows = Ebay3OrderMetric::query()
            ->whereBetween('order_date', [$padFrom, $padTo])
            ->whereNotNull('raw_payload')
            ->get(['order_id', 'raw_payload']);

        foreach ($rows as $row) {
            $oid = trim((string) $row->order_id);
            if ($oid === '' || isset($byOrder[$oid])) {
                continue;
            }
            $raw = is_array($row->raw_payload)
                ? $row->raw_payload
                : json_decode((string) $row->raw_payload, true);
            if (is_array($raw)) {
                $byOrder[$oid] = $raw;
            }
        }

        if ($byOrder === []) {
            return null;
        }

        $total = 0.0;
        foreach ($byOrder as $raw) {
            $sale = self::ebayPayloadSaleIfInTimezoneRange($raw, $fromYmd, $toYmd, $tz);
            if ($sale !== null) {
                $total += $sale;
            }
        }

        return round($total, 2);
    }

    private static function sumEbay3SalesForPacificDates(string $fromYmd, string $toYmd): float
    {
        $byOrder = [];
        Ebay3DailyData::query()
            ->where('period', 'l30')
            ->whereDate('creation_date', '>=', $fromYmd)
            ->whereDate('creation_date', '<=', $toYmd)
            ->get()
            ->each(function ($row) use (&$byOrder, $fromYmd, $toYmd) {
                if (($row->cancel_status ?? '') === 'CANCELED' || ($row->order_payment_status ?? '') === 'FULLY_REFUNDED') {
                    return;
                }
                $day = $row->creation_date ? Carbon::parse($row->creation_date)->format('Y-m-d') : null;
                if ($day === null || $day < $fromYmd || $day > $toYmd) {
                    return;
                }
                $oid = (string) $row->order_id;
                if (! isset($byOrder[$oid])) {
                    $byOrder[$oid] = ['total_price' => (float) ($row->total_price ?? 0), 'car' => 0.0];
                }
                $byOrder[$oid]['car'] += (float) ($row->ebay_collect_and_remit_tax ?? 0);
            });

        $total = 0.0;
        foreach ($byOrder as $v) {
            $total += round($v['total_price'] + $v['car'], 2);
        }

        return round($total, 2);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function loadEbayOrderPayloadsForTimezone(int $which, string $fromYmd, string $toYmd, string $tz): array
    {
        $padFrom = Carbon::parse($fromYmd, $tz)->subDay()->startOfDay();
        $padTo = Carbon::parse($toYmd, $tz)->addDay()->endOfDay();

        $byOrder = [];
        $metricsModel = $which === 1 ? Ebay1OrderMetric::class : Ebay2OrderMetric::class;
        $metricsTable = $which === 1 ? 'ebay1_order_metrics' : 'ebay2_order_metrics';

        if (Schema::hasTable($metricsTable)) {
            $rows = $metricsModel::query()
                ->whereBetween('order_date', [$padFrom, $padTo])
                ->whereNotNull('raw_payload')
                ->get(['order_id', 'raw_payload']);

            foreach ($rows as $row) {
                $oid = trim((string) $row->order_id);
                if ($oid === '' || isset($byOrder[$oid])) {
                    continue;
                }
                $raw = is_array($row->raw_payload)
                    ? $row->raw_payload
                    : json_decode((string) $row->raw_payload, true);
                if (is_array($raw)) {
                    $byOrder[$oid] = $raw;
                }
            }
        }

        if ($byOrder !== []) {
            return $byOrder;
        }

        $orderModel = $which === 1 ? EbayOrder::class : Ebay2Order::class;
        $orderTable = $which === 1 ? 'ebay_orders' : 'ebay2_orders';
        if (! Schema::hasTable($orderTable)) {
            return [];
        }

        $orders = $orderModel::query()
            ->whereIn('period', ['l30', 'l60'])
            ->whereBetween('order_date', [$padFrom, $padTo])
            ->get(['ebay_order_id', 'order_date', 'raw_data']);

        foreach ($orders as $order) {
            $oid = trim((string) $order->ebay_order_id);
            if ($oid === '' || isset($byOrder[$oid])) {
                continue;
            }
            $raw = is_array($order->raw_data)
                ? $order->raw_data
                : json_decode((string) $order->raw_data, true);
            if (is_array($raw)) {
                $byOrder[$oid] = $raw;
            }
        }

        return $byOrder;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private static function ebayPayloadSaleIfInTimezoneRange(array $raw, string $fromYmd, string $toYmd, string $tz): ?float
    {
        $cs = $raw['cancelStatus']['cancelState'] ?? '';
        $ps = $raw['orderPaymentStatus'] ?? '';
        if ($cs === 'CANCELED' || $ps === 'FULLY_REFUNDED') {
            return null;
        }

        $created = $raw['creationDate'] ?? null;
        if (! $created) {
            return null;
        }

        $day = Carbon::parse($created)->setTimezone($tz)->toDateString();
        if ($day < $fromYmd || $day > $toYmd) {
            return null;
        }

        $base = (float) ($raw['pricingSummary']['total']['value'] ?? 0);
        $car = 0.0;
        foreach (($raw['lineItems'] ?? []) as $li) {
            if (! is_array($li)) {
                continue;
            }
            foreach (($li['ebayCollectAndRemitTaxes'] ?? []) as $t) {
                $car += (float) ($t['amount']['value'] ?? 0);
            }
        }

        return round($base + $car, 2);
    }

    private static function sumEbay3SalesForTimezoneDates(string $fromYmd, string $toYmd, string $tz): float
    {
        $byOrder = [];
        Ebay3DailyData::query()
            ->where('period', 'l30')
            ->whereDate('creation_date', '>=', Carbon::parse($fromYmd, $tz)->subDay()->toDateString())
            ->whereDate('creation_date', '<=', Carbon::parse($toYmd, $tz)->addDay()->toDateString())
            ->get()
            ->each(function ($row) use (&$byOrder, $fromYmd, $toYmd, $tz) {
                if (($row->cancel_status ?? '') === 'CANCELED' || ($row->order_payment_status ?? '') === 'FULLY_REFUNDED') {
                    return;
                }
                $day = $row->creation_date
                    ? Carbon::parse($row->creation_date)->timezone($tz)->toDateString()
                    : null;
                if ($day === null || $day < $fromYmd || $day > $toYmd) {
                    return;
                }
                $oid = (string) $row->order_id;
                if (! isset($byOrder[$oid])) {
                    $byOrder[$oid] = ['total_price' => (float) ($row->total_price ?? 0), 'car' => 0.0];
                }
                $byOrder[$oid]['car'] += (float) ($row->ebay_collect_and_remit_tax ?? 0);
            });

        $total = 0.0;
        foreach ($byOrder as $v) {
            $total += round($v['total_price'] + $v['car'], 2);
        }

        return round($total, 2);
    }
}
