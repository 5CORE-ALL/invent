<?php

namespace App\Models;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AmazonOrder extends Model
{
    use HasFactory;

    /**
     * Total Sales mode for the daily sales page (see badgeTotalSalesByOrderDate).
     * - lines (default): Σ line price only — matches Seller Central "Ordered Product Sales" (tax excluded).
     * - order_greatest: Σ per order max(line sums, total_amount, JSON OrderTotal) — includes tax/shipping.
     * - qty_times_price: legacy Σ (quantity × price).
     */
    public const SALES_TOTAL_MODE_ORDER_GREATEST = 'order_greatest';

    public const SALES_TOTAL_MODE_LINES = 'lines';

    public const SALES_TOTAL_MODE_QTY_TIMES_PRICE = 'qty_times_price';

    /**
     * Previous Amazon→Shopify sync app was stopped on this Pacific date.
     * Orders before this stay local (already in Shopify); only FBM orders on/after this are created.
     */
    public const SHOPIFY_IMPORT_CUTOFF_DATE = '2026-08-06';

    protected $fillable = [
        'amazon_order_id',
        'order_date',
        'status',
        'total_amount',
        'currency',
        'period',
        'raw_data',
        'shopify_order_id',
        'pushed_to_shopify_at',
        'import_status',
        'fulfillment_channel',
    ];

    protected $casts = [
        'order_date' => 'datetime',
        'pushed_to_shopify_at' => 'datetime',
        'raw_data' => 'array',
    ];

    public function items()
    {
        return $this->hasMany(AmazonOrderItem::class, 'amazon_order_id');
    }

    /**
     * Decode amazon_orders.raw_data / item raw_data whether stored as array or (double) JSON string.
     *
     * @return array<string, mixed>
     */
    public static function decodeRawPayload(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Tracking stored on the Amazon order or its line items (not SP-API getOrder).
     *
     * @return array{tracking: string, carrier: string}
     */
    public function localTracking(): array
    {
        $from = self::trackingFromDecoded($this->rawPayload());
        if ($from['tracking'] !== '') {
            return $from;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        foreach ($items as $item) {
            $from = self::trackingFromDecoded(self::decodeRawPayload($item->raw_data ?? null));
            if ($from['tracking'] !== '') {
                return $from;
            }
        }

        return ['tracking' => '', 'carrier' => ''];
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array{tracking: string, carrier: string}
     */
    public static function trackingFromDecoded(?array $raw, int $depth = 0): array
    {
        if (! is_array($raw) || $depth > 2) {
            return ['tracking' => '', 'carrier' => ''];
        }

        $tn = trim((string) ($raw['tracking_number'] ?? $raw['TrackingNumber'] ?? $raw['trackingNumber'] ?? ''));
        $carrier = trim((string) ($raw['carrier'] ?? $raw['Carrier'] ?? $raw['CarrierName'] ?? $raw['carrierName'] ?? ''));

        foreach (['PackageTrackingDetails', 'packageTrackingDetails', 'shipment', 'shipping'] as $nestedKey) {
            $nested = $raw[$nestedKey] ?? null;
            if (! is_array($nested)) {
                continue;
            }
            $list = isset($nested[0]) && is_array($nested[0]) ? $nested : [$nested];
            foreach ($list as $pkg) {
                if (! is_array($pkg)) {
                    continue;
                }
                if ($tn === '') {
                    $tn = trim((string) ($pkg['TrackingNumber'] ?? $pkg['trackingNumber'] ?? $pkg['tracking_number'] ?? ''));
                }
                if ($carrier === '') {
                    $carrier = trim((string) ($pkg['CarrierCode'] ?? $pkg['carrier'] ?? $pkg['CarrierName'] ?? ''));
                }
                if ($tn !== '') {
                    break 2;
                }
            }
        }

        if ($tn === '' && $depth === 0) {
            $fromPackages = \App\Services\MarketplaceManager\AmazonSpOrdersClient::trackingFromOrderPackages($raw);
            if (is_array($fromPackages) && trim((string) ($fromPackages['tracking'] ?? '')) !== '') {
                return [
                    'tracking' => (string) $fromPackages['tracking'],
                    'carrier' => (string) ($fromPackages['carrier'] ?? ''),
                ];
            }
            foreach ((array) ($raw['OrderItems'] ?? $raw['orderItems'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $nested = self::trackingFromDecoded($item, $depth + 1);
                if ($nested['tracking'] !== '') {
                    return $nested;
                }
            }
        }

        if ($tn !== '' && preg_match('/^\d{3}-\d{7}-\d{7}$/', $tn) === 1) {
            return ['tracking' => '', 'carrier' => ''];
        }

        return ['tracking' => $tn, 'carrier' => $carrier];
    }

    /**
     * @return list<string>
     */
    public function trackingLookupRefs(): array
    {
        $refs = [];
        $amazonId = trim((string) ($this->amazon_order_id ?? ''));
        if ($amazonId !== '') {
            foreach (self::warehouseOrderRefs($amazonId) as $ref) {
                $refs[] = $ref;
            }
        }
        $raw = $this->rawPayload();
        foreach (['SellerOrderId', 'sellerOrderId'] as $key) {
            $seller = trim((string) ($raw[$key] ?? ''));
            if ($seller !== '' && ! in_array($seller, $refs, true)) {
                $refs[] = $seller;
            }
        }

        return $refs;
    }

    /**
     * Shopify/Veeqo/GOFO store Amazon copies as Amz111-… as well as the raw 3-7-7 id.
     *
     * @return list<string>
     */
    public static function warehouseOrderRefs(string $amazonOrderId): array
    {
        $amazonOrderId = trim($amazonOrderId);
        if ($amazonOrderId === '') {
            return [];
        }
        $plain = ltrim($amazonOrderId, '#');
        $refs = [$plain];
        if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $plain) === 1) {
            $compact = str_replace('-', '', $plain);
            $refs[] = $compact;
            $refs[] = 'Amz'.$plain;
            $refs[] = '#Amz'.$plain;
            $refs[] = 'Amz'.$compact;
        } elseif (! str_starts_with(strtolower($plain), 'amz')) {
            $refs[] = 'Amz'.$plain;
            $refs[] = '#Amz'.$plain;
        }

        return array_values(array_unique($refs));
    }

    /**
     * @return array<string, mixed>
     */
    public function rawPayload(): array
    {
        return self::decodeRawPayload($this->raw_data);
    }

    public function fulfillmentChannel(): string
    {
        $col = strtoupper(trim((string) ($this->fulfillment_channel ?? '')));
        if ($col !== '') {
            return $col;
        }

        $raw = $this->rawPayload();

        return strtoupper(trim((string) ($raw['FulfillmentChannel'] ?? $raw['fulfillmentChannel'] ?? '')));
    }

    public function isFba(): bool
    {
        return $this->fulfillmentChannel() === 'AFN';
    }

    public function isCancelled(): bool
    {
        $status = strtoupper(trim((string) ($this->status ?? '')));

        return in_array($status, ['CANCELED', 'CANCELLED'], true);
    }

    public static function shopifyImportCutoff(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(self::SHOPIFY_IMPORT_CUTOFF_DATE, 'America/Los_Angeles')->startOfDay();
    }

    public function isOnOrAfterShopifyImportCutoff(): bool
    {
        if (! $this->order_date) {
            return false;
        }

        return \Carbon\Carbon::parse($this->order_date)
            ->timezone('America/Los_Angeles')
            ->gte(self::shopifyImportCutoff());
    }

    /**
     * Eligible to CREATE a new Shopify order (FBM, not cancelled, on/after cutoff, not already linked).
     */
    public function canCreateShopifyOrder(): bool
    {
        if (trim((string) ($this->shopify_order_id ?? '')) !== '') {
            return false;
        }
        if ($this->isFba() || $this->isCancelled()) {
            return false;
        }

        return $this->isOnOrAfterShopifyImportCutoff();
    }

    public static function salesTotalMode(): string
    {
        // Default to `lines` (Σ item price, tax excluded) so the 30-day Total Sales badge
        // matches Amazon Seller Central "Ordered Product Sales" — same formula as the Y Sales
        // badge (productSalesByOrderDate). `order_greatest` inflated totals with tax/shipping.
        $m = strtolower(trim((string) env('AMAZON_SALES_TOTAL_MODE', self::SALES_TOTAL_MODE_LINES)));

        return match ($m) {
            self::SALES_TOTAL_MODE_ORDER_GREATEST, 'greatest', 'order_total' => self::SALES_TOTAL_MODE_ORDER_GREATEST,
            self::SALES_TOTAL_MODE_QTY_TIMES_PRICE, 'legacy', 'original' => self::SALES_TOTAL_MODE_QTY_TIMES_PRICE,
            default => self::SALES_TOTAL_MODE_LINES,
        };
    }

    /**
     * order_date is written from Amazon PurchaseDate (UTC). Format that instant as
     * UTC clock time so MySQL DATETIME compares match the stored column.
     * Passing a Pacific Carbon without this stores/filters as 00:00-23:59 PT wall
     * clock and shifts the day by 7–8 hours vs Seller Central.
     */
    public static function storedOrderDateBound(DateTimeInterface $dt): string
    {
        return \Carbon\Carbon::parse($dt)->utc()->format('Y-m-d H:i:s');
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return \Illuminate\Database\Query\Builder
     */
    public static function constrainOrderDate($query, DateTimeInterface $start, DateTimeInterface $end, string $column = 'o.order_date')
    {
        return $query
            ->where($column, '>=', self::storedOrderDateBound($start))
            ->where($column, '<=', self::storedOrderDateBound($end));
    }

    /**
     * JSON money field (Pascal or camel). Unwraps a double-encoded JSON string.
     */
    public static function jsonMoneyExtractSql(string $jsonExpr, string $pascalPath, string $camelPath): string
    {
        $payload = "CASE WHEN {$jsonExpr} IS NULL OR JSON_VALID({$jsonExpr}) = 0 THEN NULL WHEN JSON_TYPE({$jsonExpr}) = 'STRING' THEN JSON_UNQUOTE({$jsonExpr}) ELSE {$jsonExpr} END";
        $pascal = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$payload}, '{$pascalPath}')), ''), 'null')";
        $camel = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$payload}, '{$camelPath}')), ''), 'null')";

        return "IF(COALESCE(JSON_VALID({$payload}), 0) = 1, GREATEST(
            COALESCE(CAST({$pascal} AS DECIMAL(12,2)), 0),
            COALESCE(CAST({$camel} AS DECIMAL(12,2)), 0)
        ), 0)";
    }

    /**
     * Seller Central "Ordered product sales": ItemPrice − PromotionDiscount.
     * Stored amazon_order_items.price also adds ShippingPrice + GiftWrapPrice
     * (see FetchAmazonOrders) — that is NOT Amazon's Sales tile and was inflating
     * /all-marketplace-master Y Sales and L30.
     */
    public static function orderedProductSalesSql(string $itemsAlias = 'i'): string
    {
        // Precomputed once per row by MySQL (STORED generated column, same formula as below) so the
        // page does not re-parse raw_data JSON for every order line on every request.
        if (self::hasOrderedProductSalesColumn()) {
            return 'COALESCE('.$itemsAlias.'.ordered_product_sales, 0)';
        }

        return self::orderedProductSalesComputedSql($itemsAlias);
    }

    /** Cached per process: is the amazon_order_items.ordered_product_sales generated column present? */
    private static function hasOrderedProductSalesColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasColumn('amazon_order_items', 'ordered_product_sales');
            } catch (\Throwable $e) {
                $has = false;
            }
        }

        return $has;
    }

    /**
     * Same value computed from raw_data JSON at query time. Fallback until the
     * ordered_product_sales column exists. Keep in sync with the generated column's migration.
     */
    public static function orderedProductSalesComputedSql(string $itemsAlias = 'i'): string
    {
        $raw = $itemsAlias.'.raw_data';
        $item = self::jsonMoneyExtractSql($raw, '$.ItemPrice.Amount', '$.itemPrice.amount');
        $promo = self::jsonMoneyExtractSql($raw, '$.PromotionDiscount.Amount', '$.promotionDiscount.amount');
        $ship = self::jsonMoneyExtractSql($raw, '$.ShippingPrice.Amount', '$.shippingPrice.amount');
        $gift = self::jsonMoneyExtractSql($raw, '$.GiftWrapPrice.Amount', '$.giftWrapPrice.amount');
        $stored = 'COALESCE('.$itemsAlias.'.price, 0)';

        return "GREATEST(0, CASE WHEN ({$item}) > 0 THEN ({$item} - {$promo}) ELSE ({$stored} - {$ship} - {$gift}) END)";
    }

    /**
     * PHP equivalent of orderedProductSalesSql (for diagnostics / fallback).
     */
    public static function orderedProductSalesFromItem(mixed $storedPrice, mixed $raw): float
    {
        $payload = self::decodeRawPayload($raw);
        $itemPrice = (float) (data_get($payload, 'ItemPrice.Amount') ?? data_get($payload, 'itemPrice.amount') ?? 0);
        $promo = (float) (data_get($payload, 'PromotionDiscount.Amount') ?? data_get($payload, 'promotionDiscount.amount') ?? 0);
        if ($itemPrice > 0) {
            return round(max(0, $itemPrice - $promo), 2);
        }

        $ship = (float) (data_get($payload, 'ShippingPrice.Amount') ?? data_get($payload, 'shippingPrice.amount') ?? 0);
        $gift = (float) (data_get($payload, 'GiftWrapPrice.Amount') ?? data_get($payload, 'giftWrapPrice.amount') ?? 0);

        return round(max(0, (float) $storedPrice - $ship - $gift), 2);
    }

    /**
     * SQL expression: use order total when Amazon provided it; otherwise sum line items.
     *
     * @param  string  $alias  Table alias for amazon_orders in the outer query (e.g. "o")
     */
    public static function effectiveOrderTotalSql(string $alias = 'o'): string
    {
        return "CASE WHEN COALESCE({$alias}.total_amount, 0) > 0 THEN {$alias}.total_amount ELSE COALESCE((SELECT SUM(li.price) FROM amazon_order_items li WHERE li.amazon_order_id = {$alias}.id), 0) END";
    }

    /** SQL: quantity × price for an order line (legacy). */
    public static function orderItemQtyTimesPriceSql(string $itemsAlias = 'i'): string
    {
        return '(COALESCE('.$itemsAlias.'.quantity, 0) * COALESCE('.$itemsAlias.'.price, 0))';
    }

    /** Line revenue in grid: Ordered product sales (do not multiply by qty except in legacy mode). */
    public static function lineRevenueSelectSql(string $itemsAlias = 'i'): string
    {
        return self::salesTotalMode() === self::SALES_TOTAL_MODE_QTY_TIMES_PRICE
            ? self::orderItemQtyTimesPriceSql($itemsAlias)
            : self::orderedProductSalesSql($itemsAlias);
    }

    /** Sum of ordered product sales only (subquery on order id). */
    public static function orderSumLinePricesSubquery(string $orderAlias = 'o'): string
    {
        return '(SELECT COALESCE(SUM('.self::orderedProductSalesSql('li').'), 0) FROM amazon_order_items li WHERE li.amazon_order_id = '.$orderAlias.'.id)';
    }

    /** OrderTotal from raw JSON (Pascal + camel), guarded. */
    public static function orderTotalAmountFromRawJsonSql(string $orderAlias = 'o'): string
    {
        $j = "{$orderAlias}.raw_data";
        $pascal = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$j}, '$.OrderTotal.Amount')), ''), 'null')";
        $camel = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$j}, '$.orderTotal.amount')), ''), 'null')";

        return "IF(COALESCE(JSON_VALID({$j}), 0) = 1, GREATEST(
            COALESCE(CAST({$pascal} AS DECIMAL(12,2)), 0),
            COALESCE(CAST({$camel} AS DECIMAL(12,2)), 0)
        ), 0)";
    }

    /** Per-order revenue = max(line sum, column total, JSON order total). */
    public static function orderReportedRevenuePerOrderSql(string $orderAlias = 'o'): string
    {
        $lines = self::orderSumLinePricesSubquery($orderAlias);
        $col = "COALESCE({$orderAlias}.total_amount, 0)";
        $json = self::orderTotalAmountFromRawJsonSql($orderAlias);

        return "GREATEST({$lines}, {$col}, {$json})";
    }

    /** Per-order total shown on grid / filter (matches badge mode). */
    public static function perOrderTotalForBadgeSelectSql(string $orderAlias = 'o'): string
    {
        return match (self::salesTotalMode()) {
            self::SALES_TOTAL_MODE_LINES => self::orderSumLinePricesSubquery($orderAlias),
            self::SALES_TOTAL_MODE_QTY_TIMES_PRICE => '(SELECT COALESCE(SUM('.self::orderItemQtyTimesPriceSql('li').'), 0) FROM amazon_order_items li WHERE li.amazon_order_id = '.$orderAlias.'.id)',
            default => self::orderReportedRevenuePerOrderSql($orderAlias),
        };
    }

    /**
     * Total Sales for the Amazon daily sales badge: controlled by AMAZON_SALES_TOTAL_MODE.
     */
    public static function badgeTotalSalesByOrderDate(DateTimeInterface $start, DateTimeInterface $end): float
    {
        $nonCancelled = function ($q) {
            $q->whereNull('o.status')
                ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
        };

        return match (self::salesTotalMode()) {
            self::SALES_TOTAL_MODE_LINES => (float) self::constrainOrderDate(
                DB::table('amazon_orders as o')
                    ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                    ->where($nonCancelled),
                $start,
                $end
            )->sum(DB::raw(self::orderedProductSalesSql('i'))),
            self::SALES_TOTAL_MODE_QTY_TIMES_PRICE => self::revenueSumQtyTimesPriceByOrderDate($start, $end),
            default => (float) (self::constrainOrderDate(
                DB::table('amazon_orders as o')->where($nonCancelled),
                $start,
                $end
            )->selectRaw('SUM('.self::orderReportedRevenuePerOrderSql('o').') as revenue')
                ->value('revenue') ?? 0),
        };
    }

    /**
     * Product sales over a Pacific (or UTC) window — matches Seller Central
     * "Ordered product sales" / Sales tile (tax, shipping, gift wrap excluded).
     * Bounds are normalized to the UTC-stored order_date column.
     */
    public static function productSalesByOrderDate(DateTimeInterface $start, DateTimeInterface $end): float
    {
        return (float) self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                }),
            $start,
            $end
        )->sum(DB::raw(self::orderedProductSalesSql('i')));
    }

    /**
     * UTC instants [start, end) when America/Los_Angeles is PDT (UTC−7).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function pacificPdtUtcWindows(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $fromYear = (int) Carbon::parse($start)->utc()->year - 1;
        $toYear = (int) Carbon::parse($end)->utc()->year + 1;
        $windows = [];
        for ($year = $fromYear; $year <= $toYear; $year++) {
            $windows[] = [
                Carbon::parse("second sunday of march {$year} 10:00:00", 'UTC')->format('Y-m-d H:i:s'),
                Carbon::parse("first sunday of november {$year} 09:00:00", 'UTC')->format('Y-m-d H:i:s'),
            ];
        }

        return $windows;
    }

    /**
     * UTC DATETIME → Pacific calendar date in SQL.
     * Named-zone CONVERT_TZ is NULL on this MySQL (empty time_zone tables),
     * so offsets come from PHP DST windows (PDT −7, PST −8).
     */
    public static function pacificDayFromUtcDatetimeSql(string $column, DateTimeInterface $start, DateTimeInterface $end): string
    {
        $parts = [];
        foreach (self::pacificPdtUtcWindows($start, $end) as [$from, $to]) {
            $parts[] = "({$column} >= '{$from}' AND {$column} < '{$to}')";
        }
        $offsetExpr = $parts === [] ? '-8' : 'IF('.implode(' OR ', $parts).', -7, -8)';

        return "DATE(DATE_ADD({$column}, INTERVAL {$offsetExpr} HOUR))";
    }

    /**
     * Ordered product sales keyed by Pacific calendar day.
     * order_date is stored as a UTC clock DATETIME — never group with APP_TZ or SUM(i.price).
     * Aggregates in SQL so a tunnel/local client does not pull every order line.
     *
     * @return array<string, float> Y-m-d => sales
     */
    public static function productSalesGroupedByPacificDay(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $daySql = self::pacificDayFromUtcDatetimeSql('o.order_date', $start, $end);
        $rows = self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                })
                ->selectRaw("{$daySql} as pacific_day")
                ->selectRaw('SUM('.self::orderedProductSalesSql('i').') as sales')
                ->groupByRaw($daySql),
            $start,
            $end
        )->get();

        $byDay = [];
        foreach ($rows as $row) {
            $d = (string) $row->pacific_day;
            if ($d === '') {
                continue;
            }
            $byDay[$d] = round((float) $row->sales, 2);
        }

        return $byDay;
    }

    /**
     * Legacy stored-price sum (ItemPrice + shipping + gift − promo). For diagnostics only.
     */
    public static function storedLinePriceSumByOrderDate(DateTimeInterface $start, DateTimeInterface $end): float
    {
        return (float) self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                }),
            $start,
            $end
        )->sum(DB::raw('COALESCE(i.price, 0)'));
    }

    /**
     * Legacy: Σ (quantity × price) on joined lines — kept for other callers; use badgeTotalSalesByOrderDate on the sales page.
     */
    public static function revenueSumQtyTimesPriceByOrderDate(DateTimeInterface $start, DateTimeInterface $end): float
    {
        $expr = self::orderItemQtyTimesPriceSql('i');

        return (float) self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                }),
            $start,
            $end
        )->sum(DB::raw($expr));
    }

    /** Per-order sum of (quantity × price) for SELECT (legacy grid). */
    public static function orderSumQtyTimesPriceSubquery(string $orderAlias = 'o'): string
    {
        $inner = self::orderItemQtyTimesPriceSql('li');

        return "(SELECT COALESCE(SUM({$inner}), 0) FROM amazon_order_items li WHERE li.amazon_order_id = {$orderAlias}.id)";
    }

    /**
     * Rolling window used by /amazon/daily-sales: inclusive Pacific days ending yesterday.
     *
     * @return array{0: Carbon, 1: Carbon} [start, end]
     */
    public static function dailySalesL30Window(int $days = 30): array
    {
        $days = max(1, $days);
        $yesterdayPacific = Carbon::yesterday('America/Los_Angeles');
        $end = $yesterdayPacific->copy()->endOfDay();
        $start = $yesterdayPacific->copy()->subDays($days - 1)->startOfDay();

        return [$start, $end];
    }

    /**
     * SKU keys for matching Product Master / tabulator rows to amazon_order_items.sku.
     *
     * @return list<string>
     */
    public static function skuLookupKeys(?string $sku): array
    {
        $raw = trim(str_replace("\xC2\xA0", ' ', (string) $sku));
        if ($raw === '') {
            return [];
        }

        return array_values(array_unique(array_filter([
            (string) $sku,
            $raw,
            strtoupper($raw),
            AmazonDatasheet::normalizeSkuSpaces($raw),
            AmazonDatasheet::normalizeSkuForLookup($raw),
        ], fn ($key) => $key !== null && $key !== '')));
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $rows  each with sku + qty
     * @return array<string, int>
     */
    public static function indexUnitsSoldBySkuKeys(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $sku = is_array($row) ? (string) ($row['sku'] ?? '') : (string) ($row->sku ?? '');
            $qty = (int) (is_array($row) ? ($row['qty'] ?? 0) : ($row->qty ?? 0));
            if ($qty === 0) {
                continue;
            }
            foreach (self::skuLookupKeys($sku) as $key) {
                $out[$key] = ($out[$key] ?? 0) + $qty;
            }
        }

        return $out;
    }

    /**
     * Per-SKU units sold in a window — same query as /amazon/daily-sales (Σ i.quantity, not canceled).
     *
     * @return array<string, int>
     */
    public static function unitsSoldBySkuForWindow(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $rows = self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                })
                ->whereNotNull('i.sku')
                ->where('i.sku', '!=', ''),
            $start,
            $end
        )
            ->selectRaw('i.sku as sku, SUM(COALESCE(i.quantity, 0)) as qty')
            ->groupBy('i.sku')
            ->get();

        return self::indexUnitsSoldBySkuKeys($rows);
    }

    /**
     * Amazon units already pushed into Shopify whose Shopify order has no
     * shopify_raw_orders lines. Those lines were dropped (blank SKU), so
     * shopify_skus.quantity stays 0 while A L30 shows the sale.
     * Keyed by ShopifySku::compactSkuForLookup. Not already inside OV L30.
     *
     * @return array<string, int>
     */
    public static function unitsPushedMissingFromShopifyRaw(DateTimeInterface $start, DateTimeInterface $end): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('shopify_raw_orders')
            || ! \Illuminate\Support\Facades\Schema::hasColumn('amazon_orders', 'shopify_order_id')) {
            return [];
        }

        $rows = self::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->whereNotNull('o.shopify_order_id')
                ->where('o.shopify_order_id', '!=', '')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                })
                ->whereNotNull('i.sku')
                ->where('i.sku', '!=', '')
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('shopify_raw_orders as r')
                        ->whereRaw('r.order_id = CAST(o.shopify_order_id AS UNSIGNED)');
                }),
            $start,
            $end
        )
            ->selectRaw('i.sku as sku, SUM(COALESCE(i.quantity, 0)) as qty')
            ->groupBy('i.sku')
            ->get();

        return ShopifySku::indexSoldQuantitiesByCompact($rows);
    }

    public static function unitsSoldForProductSku(string $productSku, array $unitsBySku, ?string $sellerSku = null): int
    {
        $candidates = self::skuLookupKeys($productSku);
        if ($sellerSku !== null && $sellerSku !== '') {
            $candidates = array_values(array_unique(array_merge($candidates, self::skuLookupKeys($sellerSku))));
        }
        foreach ($candidates as $key) {
            if (isset($unitsBySku[$key])) {
                return (int) $unitsBySku[$key];
            }
        }

        return 0;
    }
}
