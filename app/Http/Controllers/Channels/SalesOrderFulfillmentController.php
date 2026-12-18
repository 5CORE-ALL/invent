<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\PullSofTrackingBackgroundJob;
use App\Models\AlibabaOrderMetric;
use App\Models\AliexpressOrderMetric;
use App\Models\AmazonOrder;
use App\Models\AmazonOrderItem;
use App\Models\BestBuyOrderMetric;
use App\Models\ChannelMaster;
use App\Models\ChannelMasterCalculatedData;
use App\Models\DobaDailyData;
use App\Models\DobaWarehouseShip;
use App\Models\Ebay1OrderMetric;
use App\Models\Ebay2OrderMetric;
use App\Models\Ebay3OrderMetric;
use App\Models\FaireOrderMetric;
use App\Models\MacyOrderMetric;
use App\Models\MarketplacePercentage;
use App\Models\NeweggOrderMetric;
use App\Models\ProductMaster;
use App\Models\PurchasingPowerSale;
use App\Models\ReverbOrderMetric;
use App\Models\SalesOrderFulfillmentBadgeLink;
use App\Models\SalesOrderFulfillmentDailySummary;
use App\Models\SheinOrderMetric;
use App\Models\ShopifySku;
use App\Models\Temu2Order;
use App\Models\TemuOrder;
use App\Models\Tiktok2Order;
use App\Models\TiktokOrder;
use App\Models\TopDawgOrderMetric;
use App\Models\WayfairDailyData;
use App\Jobs\FillAmazonSofTrackingForIdsJob;
use App\Jobs\SyncShipmentTrackingStatusJob;
use App\Services\GofoExpressService;
use App\Services\MarketplaceManager\ChannelTrackingApiFallbackService;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use App\Services\MarketplaceManager\Temu2OrderTrackingPullService;
use App\Services\MarketplaceManager\TemuOrderAmountParser;
use App\Services\MarketplaceManager\TemuOrderTrackingPullService;
use App\Services\MarketplaceManager\AmazonTrackingSyncService;
use App\Services\MarketplaceManager\VeeqoShopifyFulfillmentService;
use App\Services\SheinApiService;
use App\Services\ShipmentTrackingService;
use App\Services\Support\MarketplaceApiConfigService;
use App\Support\Marketplace\SofOrderCancelDetector;
use App\Support\DobaTrackingNumber;
use App\Support\TrackingCarrierGuesser;
use App\Services\FourSellerApiService;
use App\Services\TemuShopifySalesService;
use App\Services\VeeqoApiService;
use App\Support\ProductMasterTemuShip;
use App\Support\ProductMasterShipBb;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sales Order Fulfillment — Tabulator of active channels from channel_master
 * (same source as /all-marketplace-master Active Channels Master).
 */
class SalesOrderFulfillmentController extends Controller
{
    /** @var list<string> */
    public const TOP_BADGE_KEYS = ['gofo', 'veeqo', 'shopify', 'others'];

    /**
     * Channels whose GPFT/GROI/NPFT/NROI always ignore ship: gross profit per unit = (Price × Margin) − LP.
     * Business5Core and B5C B2B are the same channel. Best Buy and Purchasing Power use Ship BB;
     * Temu, Temu2 and Temu3 use Ship Temu.
     */
    protected const SITE_PROFIT_NO_SHIP_SLUGS = ['faire', 'topdawg', 'wayfair', 'alibaba', 'business5core', 'b5cb2b', 'depop', 'vinted'];

    /**
     * Channels that ignore ship only when the order uses a prepaid label (row ship_rule = 'prepaid');
     * when the seller delivers (ship_rule = 'seller') they subtract the default ship.
     */
    protected const SITE_PROFIT_PREPAID_AWARE_SLUGS = ['doba', 'mercari'];

    /** Max orders per HTTP Pull Tracking request (keep under nginx/proxy gateway timeout). */
    protected const HTTP_PULL_MAX = 8;

    /** Stop HTTP Pull Tracking after this many seconds and return partial results. */
    protected const HTTP_PULL_DEADLINE_SECONDS = 24.0;

    /** Calendar and display timezone for this page (EST/EDT). */
    public const SOF_TIMEZONE = 'America/New_York';

    protected function sofTimezone(): string
    {
        return self::SOF_TIMEZONE;
    }

    /** Naive DB datetimes follow the app timezone (Pacific). */
    protected function sofStorageTimezone(): string
    {
        return (string) (config('app.timezone') ?: 'America/Los_Angeles');
    }

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedLabelCreatedRows = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedPendingRows = null;

    /** @var array<string, true>|null */
    protected ?array $gofoEmptyOnceIgnoredIds = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedInvoicedRows = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedRecdTransitCandidates = null;

    public function __construct(
        protected MarketplaceApiConfigService $apiConfig
    ) {}

    public function index(GofoExpressService $gofo, VeeqoApiService $veeqo): View
    {
        $veeqoConfigured = $veeqo->isConfigured();
        $veeqoCarriers = [];
        if ($veeqoConfigured) {
            try {
                $veeqoCarriers = $veeqo->carrierOptions();
            } catch (\Throwable $e) {
                $veeqoCarriers = [];
            }
        }

        $sofChannels = collect(MarketplaceManagerRegistry::channels())
            ->filter(fn ($c) => ($c['enabled'] ?? false) === true)
            ->map(fn ($c) => [
                'slug' => (string) ($c['slug'] ?? ''),
                'label' => (string) ($c['label'] ?? ($c['slug'] ?? '')),
            ])
            ->filter(fn ($c) => ($c['slug'] ?? '') !== '')
            ->values()
            ->all();

        return view('channels.sales_order_fulfillment', [
            'topBadges' => $this->topBadgePayload(),
            'gofoApiConfigured' => $gofo->isConfigured(),
            'gofoApiBase' => (string) config('services.gofo.api_base', ''),
            'veeqoApiConfigured' => $veeqoConfigured,
            'veeqoApiBase' => (string) config('services.veeqo.api_base', ''),
            'veeqoCarriers' => $veeqoCarriers,
            'sofChannels' => $sofChannels,
        ]);
    }

    public function data(): JsonResponse
    {
        try {
            @set_time_limit(120);
            if (! Schema::hasTable('channel_master')) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'count' => 0,
                ]);
            }

            $hasLogo = Schema::hasColumn('channel_master', 'logo');
            $hasSellerLink = Schema::hasColumn('channel_master', 'seller_link');
            $hasAlias = Schema::hasColumn('channel_master', 'alias');
            $hasMissingLink = Schema::hasColumn('channel_master', 'missing_link');
            $hasChOrdersLink = Schema::hasColumn('channel_master', 'ch_orders_link');

            $columns = ['id', 'channel', 'status'];
            if ($hasLogo) {
                $columns[] = 'logo';
            }
            if ($hasSellerLink) {
                $columns[] = 'seller_link';
            }
            if ($hasAlias) {
                $columns[] = 'alias';
            }
            if ($hasMissingLink) {
                $columns[] = 'missing_link';
            }
            if ($hasChOrdersLink) {
                $columns[] = 'ch_orders_link';
            }

            $rows = ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->whereNotNull('channel')
                ->where('channel', '!=', '')
                ->orderBy('channel')
                ->get($columns);

            $this->autoFillMissingChOrdersLinks();
            $managerByMpKey = $this->managerChannelsByMpKey();
            $pendingBySlug = $this->pendingOrderCountsBySlug();

            $data = $rows->map(function ($row) use ($hasLogo, $hasSellerLink, $hasAlias, $hasMissingLink, $hasChOrdersLink, $managerByMpKey, $pendingBySlug) {
                $channel = trim((string) $row->channel);
                $manager = $managerByMpKey[strtolower($channel)] ?? null;
                $slug = $manager['slug'] ?? null;
                $hasManager = $slug !== null;
                $connected = $hasManager ? $this->apiConfig->isConfigured($slug) : false;
                $pending = $hasManager ? (int) ($pendingBySlug[$slug] ?? 0) : null;
                $ordersUrl = $slug ? route('marketplace.orders', $slug) : null;
                $chOrdersLink = $hasChOrdersLink ? trim((string) ($row->ch_orders_link ?? '')) : '';
                if ($chOrdersLink === '' && $ordersUrl) {
                    $chOrdersLink = $ordersUrl;
                }

                return [
                    'id' => $row->id,
                    'logo' => $hasLogo ? ($row->logo ?? null) : null,
                    'channel' => $channel,
                    'alias' => $hasAlias ? ($row->alias ?? null) : null,
                    'seller_link' => $hasSellerLink ? ($row->seller_link ?? null) : null,
                    'missing_link' => $hasMissingLink ? ($row->missing_link ?? null) : null,
                    'ch_orders_link' => $chOrdersLink !== '' ? $chOrdersLink : null,
                    'mm_slug' => $slug,
                    'has_manager' => $hasManager,
                    'oc_connected' => $connected,
                    'pending_count' => $pending,
                    'orders_url' => $ordersUrl,
                ];
            })->values();

            $totals = $this->collectPageSummaryTotals($data->count(), $data);

            return response()->json(array_merge([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
            ], $totals));
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load active channels.',
                'data' => [],
                'count' => 0,
                'channel_count' => 0,
                'pending_total' => 0,
                'fulfilled_24h' => 0,
                'label_created_no_tracking' => 0,
                'scan_done_24h' => 0,
                'in_transit_total' => 0,
                'in_received_total' => 0,
                'received_by_carrier_total' => 0,
                'invoiced_total' => 0,
                'delivered_total' => 0,
                'not_authorized_total' => 0,
                'all_order_total' => 0,
            ], 500);
        }
    }

    /**
     * All pending orders across Marketplace Manager channels (for Pending tab).
     * Last 30 days only.
     */
    /** Doba Analytics / API value for prepaid pickup labels. */
    protected const DOBA_PREPAID_ORDER_TYPE = 'pickup with a prepaid label';

    public function pendingData(): JsonResponse
    {
        try {
            $rows = $this->warehousePendingOrderRows();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load pending orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Label Created / No Tracking — labeled in the selected date range, carrier
     * has not scanned, and there is still no tracking number.
     * Return the grid immediately. GOFO/4Seller/Veeqo lookups run after render
     * (the page already calls pull-tracking-numbers). Doing them inside this
     * request rebuilt every order row and often hit the proxy timeout, so the
     * tab stayed on "Loading…" with a 0 count.
     */
    public function labelCreatedNoTrackingData(): JsonResponse
    {
        try {
            @set_time_limit(120);
            @ini_set('memory_limit', '512M');
            // Do not rebuild the No Scan list or run the one-time GOFO ignore here.
            // Both run after this response used to be sent, so the proxy closed the
            // connection and the grid stayed on "Loading…" while the badge already
            // showed the count from the No Scan request.
            $rows = $this->labelCreatedNoTrackingRows();
            try {
                $this->queueAmazonSofTrackingFillForRows($rows);
            } catch (\Throwable) {
            }

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
                'no_tracking_count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load Label Created / No Tracking orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    public function fulfilledData(): JsonResponse
    {
        try {
            @set_time_limit(90);
            $rows = $this->pinOrdersOlderThanHours($this->labelCreatedNoScanRows(), 24);

            return response()->json(array_merge([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ], $this->labelCreatedSplitCounts()));
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load fulfilled orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Received by carrier — Shipped/Received + In Received, last 30 days.
     */
    public function scanDoneData(): JsonResponse
    {
        try {
            $rows = $this->receivedByCarrierOrderRows();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load Recd Carrier orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Recd/Transit — last 30 days. Received by carrier and In Transit in one list.
     */
    public function inTransitData(): JsonResponse
    {
        try {
            $rows = $this->recdTransitOrderRows();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load Recd/Transit orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Alias of scanDoneData() — In Received is merged into Received by carrier.
     */
    public function inReceivedData(): JsonResponse
    {
        return $this->scanDoneData();
    }

    /**
     * Invoiced — last 30 days.
     */
    public function invoicedData(): JsonResponse
    {
        try {
            $rows = $this->excludeDisplayedInTransitRows(
                $this->excludeDisplayedDeliveredRows($this->invoicedOrderRows())
            );

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load Invoiced orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Delivered — marketplace delivered + carrier Delivered from Label Created.
     */
    public function deliveredData(): JsonResponse
    {
        try {
            $rows = $this->deliveredOrderRows();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load Delivered orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Tracking numbers the carrier API refused (USPS MID "not authorized").
     * These are not a real package status, so they are listed on their own tab.
     */
    public function notAuthorizedData(): JsonResponse
    {
        try {
            @set_time_limit(180);
            @ini_set('memory_limit', '512M');
            $rows = $this->notAuthorizedTrackingRows();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load Not Authorized tracking.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * All Order — marketplace orders from the last 30 days (original status values).
     */
    public function allOrderData(): JsonResponse
    {
        try {
            @set_time_limit(180);
            $rows = $this->collectOrderRows(
                fn (string $slug) => $this->scopedToLast30Days($this->allOrdersQuery($slug), $slug),
                true,
                true
            );

            return response()->json([
                'success' => true,
                'data' => $rows,
                'count' => count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load all orders.',
                'data' => [],
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Warehouse Doba queue — prepaid vs non-prepaid, including rows that already
     * have auto-synced tracking (those leave the global Pending tab).
     */
    public function dobaOrdersData(): JsonResponse
    {
        try {
            @set_time_limit(90);
            $grouped = $this->buildDobaWarehouseOrderRows(true);

            return response()->json([
                'success' => true,
                'non_prepaid' => $grouped['non_prepaid'],
                'prepaid' => $grouped['prepaid'],
                'done' => $grouped['done'],
                'canceled' => $grouped['canceled'],
                'non_prepaid_count' => count($grouped['non_prepaid']),
                'prepaid_count' => count($grouped['prepaid']),
                'done_count' => count($grouped['done']),
                'canceled_count' => count($grouped['canceled']),
                'open_count' => $grouped['open_count'],
                'count' => count($grouped['non_prepaid']) + count($grouped['prepaid']),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load Doba orders.',
                'non_prepaid' => [],
                'prepaid' => [],
                'done' => [],
                'canceled' => [],
                'non_prepaid_count' => 0,
                'prepaid_count' => 0,
                'done_count' => 0,
                'canceled_count' => 0,
                'open_count' => 0,
                'count' => 0,
            ], 500);
        }
    }

    /**
     * Export Doba warehouse orders (prepaid or non-prepaid) as CSV or XLSX
     * for every matching line in the selected Eastern date range.
     */
    public function dobaOrdersExport(Request $request): StreamedResponse|JsonResponse
    {
        $type = strtolower(trim((string) $request->input('type', 'non_prepaid')));
        if (! in_array($type, ['non_prepaid', 'prepaid', 'done', 'canceled'], true)) {
            return response()->json(['success' => false, 'message' => 'Invalid Doba export type.'], 422);
        }

        $format = strtolower(trim((string) $request->input('format', 'csv')));
        if (in_array($format, ['xls', 'excel'], true)) {
            $format = 'xlsx';
        }
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            return response()->json(['success' => false, 'message' => 'Invalid export format.'], 422);
        }

        $rows = $this->buildDobaWarehouseExportRows($type);
        [$from, $to] = $this->resolveOrderDateRange();
        $fromYmd = $from->timezone($this->sofTimezone())->format('Y-m-d');
        $toYmd = $to->timezone($this->sofTimezone())->format('Y-m-d');
        $label = match ($type) {
            'prepaid' => 'prepaid',
            'done' => 'done',
            'canceled' => 'canceled-refunded',
            default => 'non-prepaid',
        };
        $filename = 'doba-'.$label.'-orders-'.$fromYmd.'-to-'.$toYmd.'.'.($format === 'xlsx' ? 'xlsx' : 'csv');
        $headers = ['Order ID', 'Order Date', 'Customer Name', 'Shipping Address', 'SKU', 'Quantity'];

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                if ($out === false) {
                    return;
                }
                fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
                fputcsv($out, $headers);
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row['order_id'],
                        $row['order_date'],
                        $row['customer_name'],
                        $row['shipping_address'],
                        $row['sku'],
                        $row['quantity'],
                    ]);
                }
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Doba Orders');
            $sheet->fromArray($headers, null, 'A1');
            $r = 2;
            foreach ($rows as $row) {
                $sheet->setCellValueExplicit('A'.$r, $row['order_id'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('B'.$r, $row['order_date']);
                $sheet->setCellValue('C'.$r, $row['customer_name']);
                $sheet->setCellValue('D'.$r, $row['shipping_address']);
                $sheet->setCellValueExplicit('E'.$r, $row['sku'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('F'.$r, $row['quantity']);
                $r++;
            }
            foreach (range('A', 'F') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
            $sheet->getStyle('A1:F1')->getFont()->setBold(true);
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Local warehouse "mark shipped" — not overwritten by Doba order sync.
     */
    public function markDobaOrderShipped(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_no' => ['required', 'string', 'max:191'],
            'status' => ['nullable', 'string', 'max:20'],
            'shipped' => ['nullable'],
        ]);

        $orderNo = trim((string) $validated['order_no']);
        $status = $this->normalizeDobaWarehouseStatusInput(
            (string) ($validated['status'] ?? ''),
            $validated['shipped'] ?? null
        );
        if ($orderNo === '' || $status === null) {
            return response()->json([
                'success' => false,
                'message' => 'order_no and status (send, done, or cancel) are required.',
            ], 422);
        }

        if (! Schema::hasTable('doba_warehouse_ships')) {
            return response()->json([
                'success' => false,
                'message' => 'doba_warehouse_ships table missing — run migrations.',
            ], 500);
        }

        try {
            $this->persistDobaWarehouseStatus($orderNo, $status, $request->user()?->id);

            return response()->json([
                'success' => true,
                'order_no' => $orderNo,
                'status' => $status,
                'shipped' => $status === 'done',
                'canceled' => $status === 'canceled',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update Doba shipped flag.',
            ], 500);
        }
    }

    public function markDobaOrdersShippedBulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_nos' => ['required', 'array', 'min:1', 'max:800'],
            'order_nos.*' => ['string', 'max:191'],
            'shipped' => ['required'],
        ]);

        $shipped = filter_var($validated['shipped'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($shipped === null) {
            return response()->json([
                'success' => false,
                'message' => 'shipped is required.',
            ], 422);
        }

        $orderNos = array_values(array_unique(array_filter(array_map(
            static fn ($no) => trim((string) $no),
            $validated['order_nos']
        ))));
        if ($orderNos === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one order.',
            ], 422);
        }

        if (! Schema::hasTable('doba_warehouse_ships')) {
            return response()->json([
                'success' => false,
                'message' => 'doba_warehouse_ships table missing — run migrations.',
            ], 500);
        }

        try {
            $userId = $request->user()?->id;
            $now = now();
            $updated = 0;
            foreach ($orderNos as $orderNo) {
                $this->persistDobaWarehouseStatus($orderNo, $shipped ? 'done' : 'send', $userId, $now);
                $updated++;
            }

            return response()->json([
                'success' => true,
                'shipped' => $shipped,
                'updated' => $updated,
                'order_nos' => $orderNos,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update Doba shipped flags.',
            ], 500);
        }
    }

    protected function requestWantsShippedDobaOrders(): bool
    {
        $raw = request()->input('include_shipped', false);

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{non_prepaid: list<array<string, mixed>>, prepaid: list<array<string, mixed>>, done: list<array<string, mixed>>, canceled: list<array<string, mixed>>, open_count: int}
     */
    protected function buildDobaWarehouseOrderRows(bool $includeShipped): array
    {
        $empty = ['non_prepaid' => [], 'prepaid' => [], 'done' => [], 'canceled' => [], 'open_count' => 0];
        if (! Schema::hasTable('doba_daily_data')) {
            return $empty;
        }

        $query = $this->scopedToLast30Days(DobaDailyData::query(), 'doba');
        if ($query === null) {
            return $empty;
        }

        $this->fetchRecentDobaOrders();

        $query->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT IN (?, ?)", ['COMPLETED', 'DELIVERED']);

        $select = [
            'id', 'order_no', 'platform_order_no', 'order_time', 'updated_at',
            'order_status', 'order_type', 'sku', 'product_name', 'quantity',
            'total_price', 'item_price', 'tracking_number', 'carrier_name',
        ];
        if (Schema::hasColumn('doba_daily_data', 'order_json')) {
            $select[] = 'order_json';
        }
        if (Schema::hasColumn('doba_daily_data', 'shopify_order_id')) {
            $select[] = 'shopify_order_id';
        }
        if (Schema::hasColumn('doba_daily_data', 'shipping_city')) {
            $select[] = 'shipping_city';
        }
        $lines = $query->orderByDesc('order_time')->get($select);

        $warehouseByOrder = $this->dobaWarehouseDispositionByOrder();

        $byOrder = [];
        foreach ($lines as $line) {
            $orderNo = trim((string) ($line->order_no ?? ''));
            if ($orderNo === '') {
                continue;
            }
            if (! isset($byOrder[$orderNo])) {
                $whStatus = $warehouseByOrder[$orderNo]['status'] ?? 'send';
                $apiCanceled = SofOrderCancelDetector::statusLooksCancelled((string) ($line->order_status ?? ''));
                $effective = ($whStatus === 'canceled' || $apiCanceled) ? 'canceled' : $whStatus;
                $byOrder[$orderNo] = [
                    'id' => 'doba-wh-'.$orderNo,
                    'row_id' => (int) $line->id,
                    'show_id' => (int) $line->id,
                    'mm_slug' => 'doba',
                    'channel_label' => 'Doba',
                    'order_id' => $orderNo,
                    'order_id_api' => $orderNo,
                    'order_number' => trim((string) ($line->platform_order_no ?: $orderNo)),
                    'order_date' => $this->formatOrderDate($line->order_time ?? null),
                    'updated_at' => $this->formatOrderDate($line->updated_at ?? null),
                    'status' => trim((string) ($line->order_status ?? '')),
                    'status_label' => trim((string) ($line->order_status ?? '')) ?: '—',
                    'order_type' => trim((string) ($line->order_type ?? '')),
                    'is_prepaid' => $this->dobaLineIsPrepaid($line),
                    'sku' => '',
                    'skus' => [],
                    'display_title' => '',
                    'titles' => [],
                    'quantity' => 0,
                    'amount' => null,
                    'tracking_number' => null,
                    'tracking_company' => null,
                    'prepaid_label_url' => null,
                    'shopify_order_id' => '',
                    'shopify_order_number' => '',
                    'shipping_city' => trim((string) ($line->shipping_city ?? '')),
                    'item_price' => is_numeric($line->item_price ?? null) ? (float) $line->item_price : null,
                    'warehouse_status' => $effective,
                    'warehouse_shipped' => $effective === 'done',
                    'warehouse_canceled' => $effective === 'canceled',
                    'warehouse_shipped_at' => $warehouseByOrder[$orderNo]['at'] ?? null,
                    'order_url' => route('marketplace.orders.show', [
                        'marketplace' => 'doba',
                        'order' => (int) $line->id,
                    ]),
                    'orders_url' => route('marketplace.orders', 'doba'),
                ];
            }

            $row = &$byOrder[$orderNo];
            if (SofOrderCancelDetector::statusLooksCancelled((string) ($line->order_status ?? ''))) {
                $row['warehouse_status'] = 'canceled';
                $row['warehouse_canceled'] = true;
                $row['warehouse_shipped'] = false;
            }
            $sku = trim((string) ($line->sku ?? ''));
            if ($sku !== '' && ! in_array($sku, $row['skus'], true)) {
                $row['skus'][] = $sku;
            }
            $title = trim((string) ($line->product_name ?? ''));
            if ($title !== '' && ! in_array($title, $row['titles'], true)) {
                $row['titles'][] = $title;
            }
            $row['quantity'] += max(0, (int) ($line->quantity ?? 0));
            $amt = $line->total_price ?? $line->item_price ?? null;
            if (is_numeric($amt)) {
                $row['amount'] = max((float) ($row['amount'] ?? 0), (float) $amt);
            }
            $fromLabel = $this->dobaTrackingFromStoredOrder($line);
            $tn = $fromLabel['tracking'];
            if ($tn !== '' && trim((string) ($row['tracking_number'] ?? '')) === '') {
                $row['tracking_number'] = $tn;
            }
            $carrier = $fromLabel['carrier'] !== ''
                ? $fromLabel['carrier']
                : trim((string) ($line->carrier_name ?? ''));
            if ($carrier !== '' && trim((string) ($row['tracking_company'] ?? '')) === '') {
                $row['tracking_company'] = $carrier;
            }
            $tagKind = $this->dobaShopifyTagKind($line->order_json ?? null);
            if ($tagKind === 'seller' && empty($row['prepaid_tag'])) {
                $row['seller_delivery'] = true;
                $row['is_prepaid'] = false;
            } elseif ($tagKind === 'prepaid') {
                $row['prepaid_tag'] = true;
                $row['seller_delivery'] = false;
                $row['is_prepaid'] = true;
                $row['order_type'] = trim((string) ($line->order_type ?? $row['order_type'] ?? ''));
            } elseif (! $row['is_prepaid'] && $this->dobaLineIsPrepaid($line)) {
                $row['is_prepaid'] = true;
                $row['order_type'] = trim((string) ($line->order_type ?? $row['order_type'] ?? ''));
            }
            if (($row['prepaid_label_url'] ?? '') === '') {
                $labelUrl = $this->extractDobaPrepaidLabelUrl($line->order_json ?? null);
                if ($labelUrl !== null) {
                    $row['prepaid_label_url'] = $labelUrl;
                }
            }
            $sid = $this->normalizeShopifyOrderIdDisplay((string) ($line->shopify_order_id ?? ''));
            if ($sid !== '' && $sid !== $orderNo && ($row['shopify_order_id'] ?? '') === '') {
                $row['shopify_order_id'] = $sid;
            }
            if (trim((string) ($row['shipping_city'] ?? '')) === '') {
                $row['shipping_city'] = trim((string) ($line->shipping_city ?? ''));
            }
            if (($row['item_price'] ?? null) === null && is_numeric($line->item_price ?? null)) {
                $row['item_price'] = (float) $line->item_price;
            }
            unset($row);
        }

        $this->attachDobaShopifyOrderIds($byOrder);

        $nonPrepaid = [];
        $prepaid = [];
        $done = [];
        $canceled = [];
        $openCount = 0;
        $labelCandidates = [];
        foreach ($byOrder as $row) {
            $row['sku'] = implode(', ', $row['skus']);
            $row['display_title'] = implode(' · ', $row['titles']);
            unset($row['skus'], $row['titles'], $row['shipping_city'], $row['item_price']);
            if (! empty($row['warehouse_canceled'])) {
                $canceled[] = $row;
                continue;
            }
            if ($row['warehouse_shipped']) {
                $done[] = $row;
                continue;
            }
            if (empty($row['is_prepaid']) || ! empty($row['seller_delivery'])) {
                $nonPrepaid[] = $row;

                continue;
            }
            $labelCandidates[] = $row;
        }

        $labelCandidates = $this->attachShipmentStatusToOrderRows($labelCandidates);
        $labelCandidates = $this->fillMissingDobaPrepaidLabels($labelCandidates);
        $labelCandidates = $this->fetchMissingDobaPrepaidLabels($labelCandidates);
        foreach ($labelCandidates as $row) {
            if (! empty($row['seller_delivery'])) {
                continue;
            }
            $row['is_prepaid'] = true;
            $prepaid[] = $row;
        }
        $this->fulfillOpenDobaPrepaidOnShopify($prepaid);
        $openCount = count($prepaid) + count($nonPrepaid);

        return [
            'non_prepaid' => $nonPrepaid,
            'prepaid' => $prepaid,
            'done' => $done,
            'canceled' => $canceled,
            'open_count' => $openCount,
        ];
    }

    /**
     * @return array<string, array{status: string, at: string|null}>
     */
    protected function dobaWarehouseDispositionByOrder(): array
    {
        $out = [];
        if (! Schema::hasTable('doba_warehouse_ships')) {
            return $out;
        }

        $cols = ['order_no', 'shipped', 'shipped_at'];
        if (Schema::hasColumn('doba_warehouse_ships', 'status')) {
            $cols[] = 'status';
        }

        foreach (DobaWarehouseShip::query()->get($cols) as $ship) {
            $key = trim((string) ($ship->order_no ?? ''));
            if ($key === '') {
                continue;
            }
            $out[$key] = [
                'status' => $this->resolveDobaWarehouseStatus($ship),
                'at' => $ship->shipped_at ? $this->formatOrderDate($ship->shipped_at) : null,
            ];
        }

        return $out;
    }

    protected function resolveDobaWarehouseStatus(DobaWarehouseShip $ship): string
    {
        $status = strtolower(trim((string) ($ship->status ?? '')));
        if ($status === 'cancel') {
            $status = 'canceled';
        }
        if (in_array($status, ['send', 'done', 'canceled'], true)) {
            return $status;
        }

        return $ship->shipped ? 'done' : 'canceled';
    }

    protected function normalizeDobaWarehouseStatusInput(string $status, mixed $shipped): ?string
    {
        $status = strtolower(trim($status));
        if ($status === 'cancel') {
            $status = 'canceled';
        }
        if (in_array($status, ['send', 'done', 'canceled'], true)) {
            return $status;
        }

        $flag = filter_var($shipped, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($flag === null) {
            return null;
        }

        return $flag ? 'done' : 'send';
    }

    protected function persistDobaWarehouseStatus(string $orderNo, string $status, ?int $userId, mixed $now = null): void
    {
        if ($status === 'send') {
            DobaWarehouseShip::query()->where('order_no', $orderNo)->delete();

            return;
        }

        $payload = [
            'shipped' => $status === 'done',
            'shipped_at' => $now ?? now(),
            'shipped_by' => $userId,
        ];
        if (Schema::hasColumn('doba_warehouse_ships', 'status')) {
            $payload['status'] = $status;
        }

        DobaWarehouseShip::query()->updateOrCreate(
            ['order_no' => $orderNo],
            $payload
        );
    }

    protected function dobaLineIsPrepaid(object $line): bool
    {
        $tagKind = $this->dobaShopifyTagKind($line->order_json ?? null);
        if ($tagKind === 'seller') {
            return false;
        }
        if ($tagKind === 'prepaid') {
            return true;
        }
        $type = strtolower(trim((string) ($line->order_type ?? '')));
        if (str_contains($type, 'seller') && str_contains($type, 'deliver')) {
            return false;
        }
        if ($this->dobaOrderTypeIsPrepaid($type)) {
            return true;
        }

        return $this->extractDobaPrepaidLabelUrl($line->order_json ?? null) !== null;
    }

    /**
     * Shopify tag on a stored Doba row: prepaid label, or seller delivery.
     */
    protected function dobaShopifyTagKind(mixed $orderJson): ?string
    {
        if (is_string($orderJson)) {
            $decoded = json_decode($orderJson, true);
            $orderJson = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($orderJson)) {
            return null;
        }
        $tags = strtolower(trim((string) ($orderJson['tags'] ?? '')));
        if ($tags === '' && isset($orderJson['order']) && is_array($orderJson['order'])) {
            $tags = strtolower(trim((string) ($orderJson['order']['tags'] ?? '')));
        }
        if ($tags === '') {
            return null;
        }
        if (preg_match('/prepaid[\s\-]*label/', $tags) === 1) {
            return 'prepaid';
        }
        if (preg_match('/seller[\s\-]*delivery/', $tags) === 1) {
            return 'seller';
        }

        return null;
    }

    /**
     * Store the newest Doba orders before the grid is built. The daily job
     * runs once a day, so orders created after that never reached this tab.
     */
    protected function fetchRecentDobaOrders(): void
    {
        if (! Cache::add('sof.doba.recent.fetch', 1, now()->addMinutes(2))) {
            return;
        }

        $stored = 0;
        try {
            $stored = app(\App\Services\MarketplaceManager\DobaOrderSyncService::class)
                ->fetchRecentOrders(14, 10);
        } catch (\Throwable $e) {
            report($e);
        }
        if ($stored === 0) {
            Cache::forget('sof.doba.recent.fetch');
        }

        try {
            app(\App\Services\MarketplaceManager\VeeqoShopifyFulfillmentService::class)
                ->linkRecentUnfulfilledDobaOrders();
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            app(\App\Services\MarketplaceManager\DobaOrderPushService::class)
                ->backfillMissingShopifyTypeTags(15);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Prepaid Doba already has its label. It is not written onto Shopify.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    protected function fulfillOpenDobaPrepaidOnShopify(array $rows): void
    {
    }

    /**
     * Prepaid labels stay on the Doba tab only until Doba or the carrier moves them.
     *
     * @param  array<string, mixed>  $row
     */
    protected function dobaPrepaidRowHasMoved(array $row): bool
    {
        if ($this->dobaStatusIsInTransit((string) ($row['status'] ?? ''))) {
            return true;
        }
        $marketplace = strtolower(str_replace([' ', '-', '_'], '', trim((string) ($row['status'] ?? ''))));
        if (in_array($marketplace, ['delivered', 'completed'], true)) {
            return true;
        }
        if ($this->rowDisplayedAsInTransit($row) || $this->rowDisplayedAsDelivered($row)) {
            return true;
        }

        return $this->carrierStatusHasLeftLabelCreated($row['shipment_status'] ?? null);
    }

    /**
     * Doba keeps the waybill on buyerPrepaidLabelList, not the empty order trackingNumber.
     *
     * @return array{tracking: string, carrier: string}
     */
    protected function dobaTrackingFromStoredOrder(object $line): array
    {
        $tracking = DobaTrackingNumber::sanitize((string) ($line->tracking_number ?? ''));
        $carrier = $this->dobaCarrierName(trim((string) ($line->carrier_name ?? '')), $tracking);
        if ($tracking !== '') {
            return ['tracking' => $tracking, 'carrier' => $carrier];
        }

        $payload = $line->order_json ?? null;
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($payload)) {
            return ['tracking' => '', 'carrier' => $carrier];
        }

        $hit = DobaTrackingNumber::fromOrderPayload($payload);
        if ($hit['tracking'] === '') {
            return ['tracking' => '', 'carrier' => $carrier];
        }

        $carrier = $this->dobaCarrierName($hit['carrier'] !== '' ? $hit['carrier'] : $carrier, $hit['tracking']);
        $orderNo = trim((string) ($line->order_no ?? ''));
        if ($orderNo !== '') {
            try {
                DobaDailyData::query()
                    ->where('order_no', $orderNo)
                    ->where(function ($q) {
                        $q->whereNull('tracking_number')->orWhere('tracking_number', '');
                    })
                    ->update([
                        'tracking_number' => substr($hit['tracking'], 0, 100),
                        'carrier_name' => $carrier !== '' ? substr($carrier, 0, 50) : null,
                    ]);
            } catch (\Throwable) {
                // Display still uses the label number if the column write fails.
            }
        }

        return ['tracking' => $hit['tracking'], 'carrier' => $carrier];
    }

    protected function dobaCarrierName(string $carrier, string $tracking): string
    {
        $carrier = trim($carrier);
        if (str_contains(strtolower($carrier), 'seller') && str_contains(strtolower($carrier), 'own')) {
            $carrier = '';
        }

        return (string) (TrackingCarrierGuesser::fill($carrier, $tracking) ?? '');
    }

    protected function dobaOrderTypeIsPrepaid(string $orderType): bool
    {
        $type = strtolower(trim($orderType));

        return $type === self::DOBA_PREPAID_ORDER_TYPE || str_contains($type, 'prepaid');
    }

    /**
     * Doba "In Transit" / "IN_TRANSIT" / "InTransit" — those orders belong on the In Transit tab.
     */
    protected function dobaStatusIsInTransit(?string $status): bool
    {
        $norm = str_replace([' ', '_', '-'], '', strtoupper(trim((string) $status)));

        return $norm === 'INTRANSIT';
    }

    protected function dobaInTransitStatusSql(string $column = 'order_status'): string
    {
        return "REPLACE(REPLACE(REPLACE(UPPER(TRIM(COALESCE({$column}, ''))), ' ', ''), '_', ''), '-', '') = 'INTRANSIT'";
    }

    /**
     * One export row per Doba line item in the request date range.
     *
     * @return list<array{order_id: string, order_date: string, customer_name: string, shipping_address: string, sku: string, quantity: int}>
     */
    protected function buildDobaWarehouseExportRows(string $type): array
    {
        if (! Schema::hasTable('doba_daily_data')) {
            return [];
        }

        $query = $this->scopedToLast30Days(DobaDailyData::query(), 'doba');
        if ($query === null) {
            return [];
        }

        if ($type !== 'canceled') {
            $query->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%CANCEL%'])
                ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%REFUND%'])
                ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%VOID%']);
        }
        $query->whereRaw('NOT ('.$this->dobaInTransitStatusSql().')');

        $columns = ['order_no', 'order_time', 'order_type', 'sku', 'quantity'];
        foreach ([
            'receiver_name',
            'shipping_address1',
            'shipping_address2',
            'shipping_city',
            'shipping_state',
            'shipping_postal_code',
            'shipping_country',
        ] as $col) {
            if (Schema::hasColumn('doba_daily_data', $col)) {
                $columns[] = $col;
            }
        }

        $doneNos = [];
        $canceledNos = [];
        foreach ($this->dobaWarehouseDispositionByOrder() as $orderNo => $info) {
            if (($info['status'] ?? '') === 'done') {
                $doneNos[$orderNo] = true;
            }
            if (($info['status'] ?? '') === 'canceled') {
                $canceledNos[$orderNo] = true;
            }
        }

        if (Schema::hasColumn('doba_daily_data', 'order_status') && ! in_array('order_status', $columns, true)) {
            $columns[] = 'order_status';
        }

        $lines = $query->orderByDesc('order_time')->orderBy('order_no')->get($columns);
        $rows = [];
        foreach ($lines as $line) {
            $orderNo = trim((string) ($line->order_no ?? ''));
            if ($orderNo === '') {
                continue;
            }
            $isPrepaid = $this->dobaOrderTypeIsPrepaid((string) ($line->order_type ?? ''));
            $apiCanceled = SofOrderCancelDetector::statusLooksCancelled((string) ($line->order_status ?? ''));
            if ($type === 'canceled') {
                if (! $apiCanceled && ! isset($canceledNos[$orderNo])) {
                    continue;
                }
            } elseif ($type === 'done') {
                if (! isset($doneNos[$orderNo]) || $apiCanceled || isset($canceledNos[$orderNo])) {
                    continue;
                }
            } elseif (isset($doneNos[$orderNo]) || isset($canceledNos[$orderNo]) || $apiCanceled) {
                continue;
            } elseif ($isPrepaid !== ($type === 'prepaid')) {
                continue;
            }

            $rows[] = [
                'order_id' => $orderNo,
                'order_date' => $this->formatOrderDate($line->order_time ?? null) ?: '',
                'customer_name' => trim((string) ($line->receiver_name ?? '')),
                'shipping_address' => $this->formatDobaShippingAddress($line),
                'sku' => trim((string) ($line->sku ?? '')),
                'quantity' => max(0, (int) ($line->quantity ?? 0)),
            ];
        }

        return $rows;
    }

    protected function formatDobaShippingAddress(object $line): string
    {
        $cityStateZip = trim(implode(' ', array_filter([
            trim((string) ($line->shipping_city ?? '')),
            trim((string) ($line->shipping_state ?? '')),
            trim((string) ($line->shipping_postal_code ?? '')),
        ], static fn ($part) => $part !== '')));

        $parts = array_values(array_filter([
            trim((string) ($line->shipping_address1 ?? '')),
            trim((string) ($line->shipping_address2 ?? '')),
            $cityStateZip,
            trim((string) ($line->shipping_country ?? '')),
        ], static fn ($part) => $part !== ''));

        return implode(', ', $parts);
    }

    /**
     * Prepaid label download URL from Doba order_json (buyerPrepaidLabelList / shippingLabels).
     */
    protected function extractDobaPrepaidLabelUrl(mixed $orderJson): ?string
    {
        $data = is_array($orderJson) ? $orderJson : json_decode((string) $orderJson, true);
        if (! is_array($data)) {
            return null;
        }

        foreach (['buyerPrepaidLabelList', 'shippingLabels', 'shippingLabelList', 'shipping'] as $key) {
            if (! isset($data[$key])) {
                continue;
            }
            $found = $this->findDobaDownloadLabelUrl($data[$key]);
            if ($found === null && $key !== 'shipping') {
                $found = $this->firstHttpsUrl($data[$key]);
            }
            if ($found !== null) {
                return $found;
            }
        }

        return $this->findDobaDownloadLabelUrl($data);
    }

    protected function firstHttpsUrl(mixed $node, int $depth = 0): ?string
    {
        if ($depth > 6) {
            return null;
        }
        if (is_string($node) && preg_match('#^https?://#i', trim($node)) === 1) {
            return rtrim(trim($node), ')",\'>');
        }
        if (! is_array($node)) {
            return null;
        }
        foreach ($node as $value) {
            $found = $this->firstHttpsUrl($value, $depth + 1);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Shopify-copied rows use the Shopify order number and have no Doba label file.
     * The label is on the Doba payload stored under the marketplace order id.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function fillMissingDobaPrepaidLabels(array $rows): array
    {
        $need = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['prepaid_label_url'] ?? '')) !== '') {
                continue;
            }
            foreach (['order_id', 'order_number', 'shopify_order_id', 'shopify_order_number'] as $key) {
                $value = trim((string) ($row[$key] ?? ''));
                if ($value !== '') {
                    $need[$value] = true;
                }
            }
        }
        if ($need === []) {
            return $rows;
        }

        $keys = array_keys($need);
        $trackings = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['prepaid_label_url'] ?? '')) !== '') {
                continue;
            }
            $tracking = DobaTrackingNumber::sanitize((string) ($row['tracking_number'] ?? ''));
            if (strlen($tracking) >= 8) {
                $trackings[$tracking] = $tracking;
            }
        }
        $relatedQuery = DobaDailyData::query()
            ->where('order_time', '>=', now()->subDays(30))
            ->where(function ($q) use ($keys, $trackings) {
                $q->whereIn('order_no', $keys)->orWhereIn('platform_order_no', $keys);
                if (Schema::hasColumn('doba_daily_data', 'shopify_order_id')) {
                    $q->orWhereIn('shopify_order_id', $keys);
                }
                if ($trackings !== [] && Schema::hasColumn('doba_daily_data', 'tracking_number')) {
                    $q->orWhereIn('tracking_number', array_values($trackings));
                }
                $q->orWhere('order_json', 'like', '%buyerPrepaid%')
                    ->orWhere('order_json', 'like', '%labelUrl%')
                    ->orWhere('order_json', 'like', '%LabelList%');
            })
            ->orderByDesc('order_time')
            ->limit(1200);
        $urlByKey = [];
        foreach ($relatedQuery->get(['order_no', 'platform_order_no', 'shopify_order_id', 'tracking_number', 'order_json']) as $line) {
            $url = $this->extractDobaPrepaidLabelUrl($line->order_json ?? null);
            if ($url === null) {
                continue;
            }
            $decoded = json_decode((string) ($line->order_json ?? ''), true);
            $payload = is_array($decoded) ? $decoded : [];
            foreach (['order_no', 'platform_order_no', 'shopify_order_id'] as $column) {
                $this->indexDobaLabelKey($urlByKey, (string) ($line->{$column} ?? ''), $url);
            }
            foreach ($this->dobaPayloadOrderIds($payload) as $orderKey) {
                $this->indexDobaLabelKey($urlByKey, $orderKey, $url);
            }
            $tracking = DobaTrackingNumber::sanitize((string) ($line->tracking_number ?? ''));
            if ($tracking === '' && $payload !== []) {
                $tracking = DobaTrackingNumber::fromOrderPayload($payload)['tracking'];
            }
            if ($tracking !== '') {
                $urlByKey['tn:'.$tracking] = $url;
            }
        }

        foreach ($rows as $index => $row) {
            if (trim((string) ($row['prepaid_label_url'] ?? '')) !== '') {
                continue;
            }
            $url = null;
            foreach (['order_id', 'order_number', 'shopify_order_id', 'shopify_order_number'] as $key) {
                $value = trim((string) ($row[$key] ?? ''));
                if ($value !== '' && isset($urlByKey[$value])) {
                    $url = $urlByKey[$value];
                    break;
                }
            }
            if ($url === null) {
                $tracking = DobaTrackingNumber::sanitize((string) ($row['tracking_number'] ?? ''));
                if ($tracking !== '' && isset($urlByKey['tn:'.$tracking])) {
                    $url = $urlByKey['tn:'.$tracking];
                }
            }
            if ($url !== null) {
                $rows[$index]['prepaid_label_url'] = $url;
                $this->rememberDobaPrepaidLabelOnRow((int) ($row['row_id'] ?? 0), $url);
            }
        }

        return $rows;
    }

    /**
     * Ask Doba for the Shopify order numbers that still have no label file.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function fetchMissingDobaPrepaidLabels(array $rows): array
    {
        $sync = app(\App\Services\MarketplaceManager\DobaOrderSyncService::class);
        $deadline = microtime(true) + 35.0;
        foreach ($rows as $index => $row) {
            if (trim((string) ($row['prepaid_label_url'] ?? '')) !== '') {
                continue;
            }
            if (microtime(true) >= $deadline) {
                break;
            }
            $orderId = trim((string) ($row['order_id'] ?? $row['order_number'] ?? ''));
            if ($orderId === '') {
                continue;
            }
            try {
                $order = $sync->fetchOrderById($orderId, true);
            } catch (\Throwable) {
                continue;
            }
            if (! is_array($order)) {
                continue;
            }
            $url = $this->extractDobaPrepaidLabelUrl($order);
            if ($url === null) {
                continue;
            }
            $rows[$index]['prepaid_label_url'] = $url;
            $this->rememberDobaPrepaidLabelOnRow((int) ($row['row_id'] ?? 0), $url);
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $urlByKey
     */
    protected function indexDobaLabelKey(array &$urlByKey, string $value, string $url): void
    {
        $value = ltrim(trim($value), '#');
        if ($value === '') {
            return;
        }
        $urlByKey[$value] = $url;
        if (preg_match('/(\d{4,9})$/', $value, $match) === 1 && $match[1] !== $value) {
            $urlByKey[$match[1]] = $url;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    protected function dobaPayloadOrderIds(array $payload): array
    {
        $ids = [];
        $walk = function (mixed $node, ?string $key) use (&$walk, &$ids): void {
            if (is_array($node)) {
                foreach ($node as $childKey => $child) {
                    $walk($child, is_string($childKey) ? $childKey : $key);
                }

                return;
            }
            if ($key === null || ! is_scalar($node)) {
                return;
            }
            if (preg_match('/order|ordbusi|platform|store|sale/i', $key) !== 1) {
                return;
            }
            $value = ltrim(trim((string) $node), '#');
            if (preg_match('/^\d{4,20}$/', $value) === 1) {
                $ids[$value] = $value;
            }
        };
        $walk($payload, null);

        return array_values($ids);
    }

    protected function rememberDobaPrepaidLabelOnRow(int $rowId, string $url): void
    {
        if ($rowId <= 0 || trim($url) === '' || ! Schema::hasTable('doba_daily_data')) {
            return;
        }
        try {
            $line = DobaDailyData::query()->find($rowId, ['id', 'order_json']);
            if ($line === null) {
                return;
            }
            $decoded = json_decode((string) ($line->order_json ?? ''), true);
            if (! is_array($decoded)) {
                $decoded = [];
            }
            if (trim((string) ($decoded['labelUrl'] ?? '')) === $url) {
                return;
            }
            $decoded['labelUrl'] = $url;
            DobaDailyData::query()->where('id', $rowId)->update([
                'order_json' => json_encode($decoded),
            ]);
        } catch (\Throwable) {
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $byOrder
     */
    protected function attachDobaShopifyOrderIds(array &$byOrder): void
    {
        foreach ($byOrder as $orderNo => $row) {
            $sid = $this->normalizeShopifyOrderIdDisplay((string) ($row['shopify_order_id'] ?? ''));
            $byOrder[$orderNo]['shopify_order_id'] = ($sid !== '' && $sid !== $orderNo) ? $sid : '';
        }
    }

    /**
     * @param  list<string>  $orderNos
     * @return array<string, array{id: string, number: string}>
     */
    protected function lookupShopifyIdsForDobaOrderNos(array $orderNos): array
    {
        $found = [];
        $orderNos = array_values(array_filter(array_map(
            static fn ($n) => trim((string) $n),
            $orderNos
        ), static fn ($n) => $n !== ''));
        if ($orderNos === []) {
            return [];
        }
        $wanted = array_fill_keys($orderNos, true);

        if (Schema::hasTable('shopify_orders') && Schema::hasColumn('shopify_orders', 'source_identifier')) {
            $rows = DB::table('shopify_orders')
                ->whereIn('source_identifier', $orderNos)
                ->get(['shopify_order_id', 'source_identifier']);
            foreach ($rows as $row) {
                $key = trim((string) ($row->source_identifier ?? ''));
                $id = $this->normalizeShopifyOrderIdDisplay((string) ($row->shopify_order_id ?? ''));
                if ($key !== '' && $id !== '' && $id !== $key) {
                    $found[$key] = ['id' => $id, 'number' => ''];
                }
            }
        }

        if (! Schema::hasTable('shopify_orders') || ! Schema::hasColumn('shopify_orders', 'raw_payload')) {
            return $found;
        }

        $rows = collect();
        try {
            $rows = DB::table('shopify_orders')
                ->select([
                    'shopify_order_id',
                    DB::raw("JSON_EXTRACT(raw_payload, '$.note_attributes') as note_attributes"),
                    DB::raw("JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.name')) as shopify_name"),
                    DB::raw("JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.id')) as payload_id"),
                ])
                ->where(function ($q) {
                    $q->where('raw_payload', 'like', '%Doba Order%')
                        ->orWhere('raw_payload', 'like', '%doba order%');
                })
                ->get();
        } catch (\Throwable) {
            $rows = DB::table('shopify_orders')
                ->select(['shopify_order_id', 'raw_payload'])
                ->where(function ($q) {
                    $q->where('raw_payload', 'like', '%Doba Order%')
                        ->orWhere('raw_payload', 'like', '%doba order%');
                })
                ->get();
        }

        foreach ($rows as $row) {
            $name = (string) ($row->shopify_name ?? '');
            $payloadId = (string) ($row->payload_id ?? '');
            $attrs = $row->note_attributes ?? null;
            if ($attrs === null && isset($row->raw_payload)) {
                $payload = json_decode((string) $row->raw_payload, true);
                $attrs = is_array($payload) ? ($payload['note_attributes'] ?? null) : null;
                $name = is_array($payload) ? (string) ($payload['name'] ?? $payload['order_number'] ?? '') : $name;
                $payloadId = is_array($payload) ? (string) ($payload['id'] ?? '') : $payloadId;
            }

            $dobaNo = $this->dobaOrderNoFromShopifyNoteAttributes($attrs);
            if ($dobaNo === null || ! isset($wanted[$dobaNo]) || isset($found[$dobaNo]['id'])) {
                continue;
            }

            $id = $this->normalizeShopifyOrderIdDisplay((string) ($row->shopify_order_id ?: $payloadId));
            $number = ltrim(trim($name), '#');
            if ($id !== '' && $id !== $dobaNo) {
                $found[$dobaNo] = [
                    'id' => $id,
                    'number' => ($number !== '' && $number !== $dobaNo) ? $number : '',
                ];
            }
        }

        return $found;
    }

    /**
     * Match open Doba warehouse rows to Shopify via Doba-channel rows in
     * shopify_raw_orders. CRM note-attributes are often stale, so we match
     * SKU + date, then break ties with city / qty / price / tracking.
     *
     * @param  array<string, array<string, mixed>>  $byOrder
     * @return array<string, array{id: string, number: string}>
     */
    protected function lookupShopifyIdsFromDobaRawOrders(array $byOrder): array
    {
        if (! Schema::hasTable('shopify_raw_orders')) {
            return [];
        }

        $dates = [];
        $missing = [];
        foreach ($byOrder as $orderNo => $row) {
            if (trim((string) ($row['shopify_order_id'] ?? '')) !== '') {
                continue;
            }
            $missing[] = $orderNo;
            $day = $this->dobaRowCalendarDate($row);
            if ($day !== null) {
                $dates[$day] = true;
            }
        }
        if ($missing === [] || $dates === []) {
            return [];
        }

        ksort($dates);
        $dayList = array_keys($dates);
        $from = date('Y-m-d', strtotime($dayList[0].' -2 days'));
        $to = date('Y-m-d', strtotime($dayList[array_key_last($dayList)].' +2 days'));

        $select = ['order_id', 'order_number', 'sku', 'order_date'];
        foreach (['quantity', 'price', 'shipping_city', 'tracking_number'] as $col) {
            if (Schema::hasColumn('shopify_raw_orders', $col)) {
                $select[] = $col;
            }
        }

        $raw = DB::table('shopify_raw_orders')
            ->select($select)
            ->where(function ($q) {
                $q->where('source_name', '145019994113')
                    ->orWhere('source_name', 'like', '%doba%')
                    ->orWhere('tags', 'like', '%doba%')
                    ->orWhere('tags', 'like', '%Doba%');
            })
            ->whereBetween('order_date', [$from, $to])
            ->get();

        $rawBySku = [];
        $idNumber = [];
        $idMeta = [];
        foreach ($raw as $row) {
            $sku = $this->normalizeDobaSkuKey((string) ($row->sku ?? ''));
            $day = substr((string) ($row->order_date ?? ''), 0, 10);
            $id = $this->normalizeShopifyOrderIdDisplay((string) ($row->order_id ?? ''));
            if ($sku === '' || $day === '' || $id === '') {
                continue;
            }
            $rawBySku[$sku][] = $row;
            $number = ltrim(trim((string) ($row->order_number ?? '')), '#');
            if ($number !== '') {
                $idNumber[$id] = $number;
            }
            $idMeta[$id] = [
                'id' => $id,
                'day' => $day,
                'qty' => (int) ($row->quantity ?? 0),
                'price' => is_numeric($row->price ?? null) ? (float) $row->price : null,
                'city' => $this->normalizeDobaCityKey((string) ($row->shipping_city ?? '')),
                'tracking' => $this->normalizeDobaTrackingKey((string) ($row->tracking_number ?? '')),
            ];
        }

        $candidatesByOrder = [];
        foreach ($missing as $orderNo) {
            $row = $byOrder[$orderNo] ?? [];
            $day = $this->dobaRowCalendarDate($row);
            $orderSkus = $this->dobaRowSkus($row);
            if ($day === null || $orderSkus === []) {
                continue;
            }
            $perSku = null;
            foreach ($orderSkus as $sku) {
                $ids = [];
                foreach ($rawBySku[$sku] ?? [] as $rawRow) {
                    $rawDay = substr((string) ($rawRow->order_date ?? ''), 0, 10);
                    $id = $this->normalizeShopifyOrderIdDisplay((string) ($rawRow->order_id ?? ''));
                    if ($id === '' || $rawDay === '') {
                        continue;
                    }
                    if (abs(strtotime($rawDay) - strtotime($day)) <= 2 * 86400) {
                        $ids[$id] = true;
                    }
                }
                $skuIds = array_keys($ids);
                $perSku = $perSku === null
                    ? $skuIds
                    : array_values(array_intersect($perSku, $skuIds));
            }
            $candidatesByOrder[$orderNo] = array_values(array_unique($perSku ?? []));
        }

        $found = [];
        $usedIds = [];
        $assign = function (string $orderNo, string $id) use (&$found, &$usedIds, $idNumber): void {
            if ($id === '' || isset($usedIds[$id]) || isset($found[$orderNo])) {
                return;
            }
            $usedIds[$id] = true;
            $found[$orderNo] = [
                'id' => $id,
                'number' => $idNumber[$id] ?? '',
            ];
        };

        foreach ($candidatesByOrder as $orderNo => $ids) {
            $open = array_values(array_filter($ids, static fn ($id) => ! isset($usedIds[$id])));
            if (count($open) === 1) {
                $assign((string) $orderNo, $open[0]);
            }
        }

        foreach ($candidatesByOrder as $orderNo => $ids) {
            if (isset($found[$orderNo])) {
                continue;
            }
            $open = array_values(array_filter($ids, static fn ($id) => ! isset($usedIds[$id])));
            if (count($open) === 1) {
                $assign((string) $orderNo, $open[0]);
                continue;
            }
            if (count($open) < 2) {
                continue;
            }
            $picked = $this->pickDobaShopifyCandidate($open, $byOrder[$orderNo] ?? [], $idMeta);
            if ($picked !== null) {
                $assign((string) $orderNo, $picked);
            }
        }

        foreach ($candidatesByOrder as $orderNo => $ids) {
            if (isset($found[$orderNo])) {
                continue;
            }
            $open = array_values(array_filter($ids, static fn ($id) => ! isset($usedIds[$id])));
            if (count($open) === 1) {
                $assign((string) $orderNo, $open[0]);
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $row
     * @param  array<string, array{id: string, day: string, qty: int, price: ?float, city: string, tracking: string}>  $idMeta
     */
    protected function pickDobaShopifyCandidate(array $ids, array $row, array $idMeta): ?string
    {
        $pool = [];
        foreach ($ids as $id) {
            if (isset($idMeta[$id])) {
                $pool[$id] = $idMeta[$id];
            }
        }
        if (count($pool) === 1) {
            return (string) array_key_first($pool);
        }
        if ($pool === []) {
            return null;
        }

        $city = $this->normalizeDobaCityKey((string) ($row['shipping_city'] ?? ''));
        if ($city !== '') {
            $byCity = array_filter($pool, static fn ($meta) => ($meta['city'] ?? '') === $city);
            if (count($byCity) === 1) {
                return (string) array_key_first($byCity);
            }
            if (count($byCity) > 1) {
                $pool = $byCity;
            }
        }

        $qty = (int) ($row['quantity'] ?? 0);
        if ($qty > 0) {
            $byQty = array_filter($pool, static fn ($meta) => (int) ($meta['qty'] ?? 0) === $qty);
            if (count($byQty) === 1) {
                return (string) array_key_first($byQty);
            }
            if (count($byQty) > 1) {
                $pool = $byQty;
            }
        }

        $price = $row['item_price'] ?? $row['amount'] ?? null;
        if (is_numeric($price)) {
            $price = (float) $price;
            $byPrice = array_filter($pool, static function ($meta) use ($price) {
                $rawPrice = $meta['price'] ?? null;

                return $rawPrice !== null && abs((float) $rawPrice - $price) < 0.06;
            });
            if (count($byPrice) === 1) {
                return (string) array_key_first($byPrice);
            }
            if (count($byPrice) > 1) {
                $pool = $byPrice;
            }
        }

        $tracking = $this->normalizeDobaTrackingKey((string) ($row['tracking_number'] ?? ''));
        if ($tracking !== '') {
            $byTracking = array_filter($pool, static fn ($meta) => ($meta['tracking'] ?? '') === $tracking);
            if (count($byTracking) === 1) {
                return (string) array_key_first($byTracking);
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $orderNoToShopifyId
     */
    protected function persistDobaShopifyOrderIds(array $orderNoToShopifyId): void
    {
        if ($orderNoToShopifyId === []
            || ! Schema::hasTable('doba_daily_data')
            || ! Schema::hasColumn('doba_daily_data', 'shopify_order_id')) {
            return;
        }

        foreach ($orderNoToShopifyId as $orderNo => $shopifyId) {
            $orderNo = trim((string) $orderNo);
            $id = $this->normalizeShopifyOrderIdDisplay((string) $shopifyId);
            if ($orderNo === '' || $id === '' || $id === $orderNo) {
                continue;
            }
            DobaDailyData::query()
                ->where('order_no', $orderNo)
                ->where(function ($q) {
                    $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
                })
                ->update(['shopify_order_id' => $id]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    protected function dobaRowSkus(array $row): array
    {
        $skus = [];
        if (! empty($row['skus']) && is_array($row['skus'])) {
            $skus = $row['skus'];
        } elseif (trim((string) ($row['sku'] ?? '')) !== '') {
            $skus = preg_split('/\s*,\s*/', (string) $row['sku']) ?: [];
        }
        $out = [];
        foreach ($skus as $sku) {
            $key = $this->normalizeDobaSkuKey((string) $sku);
            if ($key !== '') {
                $out[] = $key;
            }
        }

        return array_values(array_unique($out));
    }

    protected function dobaRowCalendarDate(array $row): ?string
    {
        $raw = trim((string) ($row['order_date'] ?? ''));
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    protected function normalizeDobaSkuKey(string $sku): string
    {
        return strtoupper(trim($sku));
    }

    protected function normalizeDobaCityKey(string $city): string
    {
        $city = strtolower(trim($city));
        $city = (string) preg_replace('/[^a-z0-9\s]/', '', $city);
        $city = (string) preg_replace('/\s+/', ' ', $city);

        return trim($city);
    }

    protected function normalizeDobaTrackingKey(string $tracking): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $tracking));
    }

    protected function dobaOrderNoFromShopifyNoteAttributes(mixed $attrs): ?string
    {
        if (is_string($attrs)) {
            $attrs = json_decode($attrs, true);
        }
        if (! is_array($attrs)) {
            return null;
        }

        foreach ($attrs as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $name = strtolower(trim((string) ($attr['name'] ?? $attr['key'] ?? '')));
            $name = rtrim($name, '.');
            if (! in_array($name, ['doba order no', 'doba order number', 'doba_order_no'], true)) {
                continue;
            }
            $value = trim((string) ($attr['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    protected function normalizeShopifyOrderIdDisplay(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('#/Order/(\d+)#', $raw, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^#?(\d+)$/', $raw, $m) === 1) {
            return $m[1];
        }

        return $raw;
    }

    protected function findDobaDownloadLabelUrl(mixed $node, int $depth = 0): ?string
    {
        if ($depth > 8) {
            return null;
        }
        if (is_string($node)) {
            $url = trim($node);
            if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
                return null;
            }
            $url = rtrim($url, ')",\'>');
            $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? ''));
            $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
            if (str_contains($host, 'doba.com') || str_contains(strtolower($url), 'label') || str_ends_with($path, '.pdf')) {
                return $url;
            }

            return null;
        }
        if (! is_array($node)) {
            return null;
        }

        foreach ($node as $key => $value) {
            if (! is_string($key) || ! is_string($value) || ! str_contains(strtolower($key), 'label')) {
                continue;
            }
            $url = trim($value);
            if (preg_match('#^https?://#i', $url) === 1) {
                return rtrim($url, ')",\'>');
            }
        }

        foreach (['url', 'labelUrl', 'label_url', 'prepaidLabelUrl', 'downloadUrl', 'fileUrl', 'link', 'labelLink', 'labelFileUrl'] as $key) {
            if (! isset($node[$key])) {
                continue;
            }
            $found = $this->findDobaDownloadLabelUrl($node[$key], $depth + 1);
            if ($found !== null) {
                return $found;
            }
        }

        foreach ($node as $value) {
            $found = $this->findDobaDownloadLabelUrl($value, $depth + 1);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  callable(string): (?Builder)  $queryForSlug
     * @return list<array<string, mixed>>
     */
    /**
     * List views do not need the stored marketplace JSON. Those blobs are large
     * enough to kill the All Order request, which leaves the grid empty.
     */
    protected function omitHeavyOrderPayloadColumns(Builder $query): void
    {
        $model = $query->getModel();
        $table = $model->getTable();
        try {
            $columns = Schema::getColumnListing($table);
        } catch (\Throwable) {
            return;
        }
        $drop = array_values(array_intersect($columns, [
            'raw_json',
            'raw_payload',
            'raw_data',
            'order_json',
            'amount_raw_json',
        ]));
        if ($drop === []) {
            return;
        }
        $keep = array_values(array_diff($columns, $drop));
        if ($keep === []) {
            return;
        }
        $query->select(array_map(static fn ($column) => $table.'.'.$column, $keep));
    }

    /**
     * Tracking saved on the order JSON (manual entry and label pulls), without loading the blob.
     */
    protected function addLightweightTrackingColumns(Builder $query, string $slug): void
    {
        $table = $query->getModel()->getTable();
        $jsonCol = null;
        foreach (['raw_payload', 'raw_json', 'raw_data', 'order_json'] as $candidate) {
            if (Schema::hasColumn($table, $candidate)) {
                $jsonCol = $candidate;
                break;
            }
        }
        if ($jsonCol === null) {
            return;
        }
        $query->addSelect(DB::raw(
            "JSON_UNQUOTE(JSON_EXTRACT({$table}.{$jsonCol}, '$.tracking_number')) as list_tracking_number"
        ));
        $query->addSelect(DB::raw(
            "COALESCE(
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$table}.{$jsonCol}, '$.tracking_company')), ''),
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$table}.{$jsonCol}, '$.carrier')), '')
            ) as list_tracking_company"
        ));
    }

    protected function omitHeavyAmazonItemPayload(Builder $query): void
    {
        $query->with(['items' => function ($items): void {
            $table = $items->getModel()->getTable();
            try {
                $columns = Schema::getColumnListing($table);
            } catch (\Throwable) {
                return;
            }
            $keep = array_values(array_diff($columns, ['raw_data', 'raw_json', 'raw_payload']));
            if ($keep === []) {
                return;
            }
            $items->select(array_map(static fn ($column) => $table.'.'.$column, $keep));
        }]);
    }

    protected function collectOrderRows(callable $queryForSlug, bool $sortByUpdatedAt, bool $useOriginalStatus = false): array
    {
        $rows = [];
        $channelMetaBySlug = $this->channelMasterMetaBySlug();

        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            if (! ($channel['enabled'] ?? false)) {
                continue;
            }

            $slug = (string) ($channel['slug'] ?? '');
            if ($slug === '') {
                continue;
            }

            $query = $queryForSlug($slug);
            if ($query === null) {
                continue;
            }

            $ordersUrl = route('marketplace.orders', $slug);
            $meta = $channelMetaBySlug[$slug] ?? ['channel_id' => null, 'ch_orders_link' => null];

            try {
                $dateCol = $this->orderDateColumn($slug);
                $updCol = $this->orderUpdatedColumn($slug);
                $ordered = clone $query;
                $this->omitHeavyOrderPayloadColumns($ordered);
                $this->addLightweightTrackingColumns($ordered, $slug);
                if ($slug === 'amazon') {
                    $this->omitHeavyAmazonItemPayload($ordered);
                }
                if ($sortByUpdatedAt && $updCol !== null) {
                    $ordered->orderByDesc($updCol);
                }
                if ($dateCol !== null) {
                    $ordered->orderByDesc($dateCol);
                }
                $ordered->orderByDesc('id');
                $orders = $ordered->get();
            } catch (\Throwable) {
                try {
                    $fallback = clone $query;
                    $this->omitHeavyOrderPayloadColumns($fallback);
                    $orders = $fallback->orderByDesc('id')->get();
                } catch (\Throwable) {
                    continue;
                }
            }

            try {
            foreach ($orders as $order) {
                $n = $this->normalizeOrderFields($slug, $order);
                $statusRaw = trim((string) ($n['status'] ?? ''));
                if ($slug === 'amazon' && $order instanceof AmazonOrder) {
                    $local = $order->localTracking();
                    $tracking = trim((string) ($local['tracking'] ?? '')) ?: null;
                    $company = trim((string) ($local['carrier'] ?? ''))
                        ?: (isset($n['tracking_company']) ? trim((string) $n['tracking_company']) : '');
                    if ($tracking === null && isset($n['tracking_number'])) {
                        $fallback = trim((string) $n['tracking_number']);
                        $tracking = $fallback !== '' && preg_match('/^\d{3}-\d{7}-\d{7}$/', $fallback) !== 1
                            ? $fallback
                            : null;
                    }
                } else {
                $tracking = $this->extractTrackingNumber($slug, $n['raw_payload'] ?? null);
                if ($tracking === null || $tracking === '') {
                    $tracking = isset($n['tracking_number']) ? trim((string) $n['tracking_number']) ?: null : null;
                }
                $company = isset($n['tracking_company']) && trim((string) $n['tracking_company']) !== ''
                    ? trim((string) $n['tracking_company'])
                    : $this->extractCarrierFromPayload($n['raw_payload'] ?? null);
                }
                // Carrier is decided from the tracking number after channel-specific fields below.
                $apiOrderId = trim((string) ($n['order_id'] ?? ''));
                $orderNumber = trim((string) ($n['order_number'] ?? ''));
                // Prefer human-readable order number (e.g. Faire display_id N8PA3FG3F8)
                // over internal API ids (e.g. bo_n8pa3fg3f8).
                $displayOrderId = $orderNumber !== '' ? $orderNumber : $apiOrderId;
                $showId = (int) ($n['show_id'] ?? $order->id);
                $hasShippingLabel = ! empty($n['has_shipping_label']);
                if ($slug === 'wayfair') {
                    $slip = trim((string) ($order->packing_slip_url ?? ''));
                    $carrierCode = trim((string) ($order->carrier_code ?? ''));
                    if ($slip !== '' || $carrierCode !== '') {
                        $hasShippingLabel = true;
                    }
                    if (trim((string) $company) === '' && $carrierCode !== '') {
                        $company = $carrierCode;
                    }
                }
                $company = TrackingCarrierGuesser::fill($company, $tracking);

                $dateSource = $n['order_date'] ?? null;
                $updatedSource = $n['updated_at'] ?? null;
                $dateTz = $slug === 'shein' ? SheinApiService::API_TIMEZONE : null;
                if (in_array($slug, ['ebay1', 'ebay2', 'ebay3'], true)) {
                    $dateSource = $this->ebayDisplayedOrderDate($order, $n);
                    $dateTz = null;
                } elseif ($slug === 'amazon') {
                    // PurchaseDate is stored as a UTC wall clock, same as eBay creationDate.
                    $dateSource = $this->utcWallClockDisplayedDate(
                        $order,
                        'order_date',
                        $n['raw_payload'] ?? null,
                        ['PurchaseDate', 'purchaseDate']
                    );
                    $dateTz = null;
                } elseif (in_array($slug, ['bestbuy', 'macy', 'tiktok', 'tiktok2'], true)) {
                    // mirakl_daily_data (and tiktok_orders / tiktok2_orders) store created_at as a UTC wall clock.
                    // Reading those digits as Pacific shows the order ~3 hours ahead in EDT.
                    $dateSource = $this->utcWallClockDisplayedDate($order, 'order_created_at', null, []);
                    $updatedSource = $this->utcWallClockDisplayedDate($order, 'order_updated_at', null, []);
                    $dateTz = null;
                } elseif (in_array($slug, ['purchasingpower', 'faire'], true)) {
                    // date_created (Purchasing Power) and order_date (Faire) are UTC wall clocks too.
                    $dateSource = $this->utcWallClockDisplayedDate($order, $slug === 'faire' ? 'order_date' : 'date_created', null, []);
                    $dateTz = null;
                }

                $rows[] = [
                    'id' => $slug.'-'.$order->id,
                    'row_id' => (int) $order->id,
                    'channel_id' => $meta['channel_id'],
                    'mm_slug' => $slug,
                    'channel_label' => (string) ($channel['label'] ?? $slug),
                    'channel_short' => (string) ($channel['short'] ?? strtoupper(substr($slug, 0, 2))),
                    'order_id' => $displayOrderId,
                    'order_id_api' => $apiOrderId,
                    'order_number' => $orderNumber !== '' ? $orderNumber : null,
                    'order_date' => $this->formatOrderDate($dateSource, $dateTz),
                    'updated_at' => $this->formatOrderDate($updatedSource),
                    'tracking_number' => $tracking,
                    'tracking_company' => $company,
                    'tracking_url' => null,
                    'shipment_status' => null,
                    'shipment_status_detail' => null,
                    'has_shipping_label' => $hasShippingLabel,
                    'shopify_fulfillment_status' => null,
                    'status' => $statusRaw,
                    'status_label' => $useOriginalStatus
                        ? ($statusRaw !== '' ? $statusRaw : '—')
                        : $this->orderStatusLabel($slug, $statusRaw),
                    'sku' => (string) ($n['sku'] ?? ''),
                    'catalog_sku' => (string) ($n['catalog_sku'] ?? ''),
                    'display_sku' => (string) ($n['display_sku'] ?? ''),
                    'display_title' => (string) ($n['display_title'] ?? ''),
                    'INV' => 0,
                    'label' => null,
                    // Doba: prepaid label orders carry no seller ship cost; seller-delivered ones do.
                    'ship_rule' => $slug === 'doba'
                        ? ($this->dobaOrderTypeIsPrepaid((string) ($order->order_type ?? '')) ? 'prepaid' : 'seller')
                        : null,
                    'quantity' => (int) ($n['quantity'] ?? 1),
                    'amount' => $this->resolveNormalizedAmount($slug, $order, $n['amount'] ?? null),
                    'unit_price_paid' => $n['unit_price_paid'] ?? null,
                    'groi_pct' => null,
                    'gpft_pct' => null,
                    'nroi_pct' => null,
                    'npft_pct' => null,
                    'import_status' => (string) ($n['import_status'] ?? ''),
                    'shopify_order_id' => (string) ($n['shopify_order_id'] ?? ''),
                    'is_cancelled' => $this->normalizedOrderIsCancelled($slug, $n),
                    'ch_orders_link' => $meta['ch_orders_link'],
                    'orders_url' => $ordersUrl,
                    'show_id' => $showId,
                    'order_url' => route('marketplace.orders.show', [
                        'marketplace' => $slug,
                        'order' => $showId,
                    ]),
                ];
            }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        usort($rows, static function (array $a, array $b) use ($sortByUpdatedAt): int {
            $ak = $sortByUpdatedAt
                ? ((string) ($a['updated_at'] ?? $a['order_date'] ?? ''))
                : ((string) ($a['order_date'] ?? ''));
            $bk = $sortByUpdatedAt
                ? ((string) ($b['updated_at'] ?? $b['order_date'] ?? ''))
                : ((string) ($b['order_date'] ?? ''));

            return strcmp($bk, $ak);
        });

        $rows = array_values($rows);
        try {
        $rows = $this->attachInvToOrderRows($rows);
        $rows = $this->attachShippingMasterLabelToOrderRows($rows);
        // Tracking and status come from the marketplace order and the carrier table.
        // Do not load shopify_raw_orders / shopify_orders for this page.
        $rows = $this->attachTemuSitesTrackingToOrderRows($rows);
        $rows = $this->attachShipmentStatusToOrderRows($rows);
        $rows = $this->attachSofShipmentOverridesToOrderRows($rows);
        $rows = $this->fillCarrierFromTrackingNumbers($rows);
        $rows = $this->preferCarrierStatusOnTrackedRows($rows);

        try {
            $rows = $this->attachCostShipDetailsToRows($rows);
        } catch (\Throwable) {
            // Keep orders even if product-master cost lookup fails.
        }

        try {
            return $this->attachSkuSiteProfitPctToRows($rows);
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
    }

    /**
     * Fallback: fill missing Temu / Temu 2 tracking from Sites daily sheets.
     * Primary source is temu:pull-tracking / temu2:pull-tracking → temu*_orders columns.
     * Does not read or write Shopify. Does not overwrite API-populated tracking.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachTemuSitesTrackingToOrderRows(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        $temuKeys = [];
        $temu2Keys = [];
        foreach ($rows as $row) {
            $slug = (string) ($row['mm_slug'] ?? '');
            if ($slug !== 'temu' && $slug !== 'temu2') {
                continue;
            }
            // Skip rows that already have API tracking.
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $candidates = [
                trim((string) ($row['order_id_api'] ?? '')),
                trim((string) ($row['order_id'] ?? '')),
                trim((string) ($row['order_number'] ?? '')),
            ];
            foreach ($candidates as $key) {
                if ($key === '') {
                    continue;
                }
                if ($slug === 'temu2') {
                    $temu2Keys[$key] = true;
                } else {
                    $temuKeys[$key] = true;
                }
            }
        }

        $temuMap = $temuKeys !== []
            ? $this->loadTemuSitesTrackingMap(array_keys($temuKeys), [
                'temu_daily_data_l7',
                'temu_daily_data_l60',
                'temu_daily_data_l70',
            ])
            : ['by_order' => [], 'by_order_sku' => []];
        $temu2Map = $temu2Keys !== []
            ? $this->loadTemuSitesTrackingMap(array_keys($temu2Keys), [
                'temu2_daily_data',
                'temu2_daily_data_l7',
                'temu2_daily_data_l60',
            ])
            : ['by_order' => [], 'by_order_sku' => []];

        foreach ($rows as &$row) {
            $slug = (string) ($row['mm_slug'] ?? '');
            if ($slug !== 'temu' && $slug !== 'temu2') {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $map = $slug === 'temu2' ? $temu2Map : $temuMap;
            $sku = trim((string) ($row['sku'] ?? ''));
            $hit = null;
            foreach ([
                trim((string) ($row['order_id_api'] ?? '')),
                trim((string) ($row['order_id'] ?? '')),
                trim((string) ($row['order_number'] ?? '')),
            ] as $orderKey) {
                if ($orderKey === '') {
                    continue;
                }
                if ($sku !== '' && isset($map['by_order_sku'][$orderKey.'|'.$sku])) {
                    $hit = $map['by_order_sku'][$orderKey.'|'.$sku];
                    break;
                }
                if (isset($map['by_order'][$orderKey])) {
                    $hit = $map['by_order'][$orderKey];
                    break;
                }
            }
            if ($hit === null) {
                continue;
            }
            if (($hit['tracking_number'] ?? '') !== '') {
                $row['tracking_number'] = $hit['tracking_number'];
            }
            if (($hit['carrier'] ?? '') !== '' && trim((string) ($row['tracking_company'] ?? '')) === '') {
                $row['tracking_company'] = $hit['carrier'];
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  list<string>  $orderIds
     * @param  list<string>  $tables
     * @return array{by_order: array<string, array{tracking_number: string, carrier: string}>, by_order_sku: array<string, array{tracking_number: string, carrier: string}>}
     */
    protected function loadTemuSitesTrackingMap(array $orderIds, array $tables): array
    {
        $byOrder = [];
        $byOrderSku = [];
        if ($orderIds === []) {
            return ['by_order' => $byOrder, 'by_order_sku' => $byOrderSku];
        }

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            try {
                $query = DB::table($table)
                    ->select(['order_id', 'contribution_sku', 'tracking_number', 'carrier', 'id'])
                    ->whereIn('order_id', $orderIds)
                    ->whereNotNull('tracking_number')
                    ->where('tracking_number', '!=', '')
                    ->orderByDesc('id');

                foreach ($query->get() as $srow) {
                    $oid = trim((string) ($srow->order_id ?? ''));
                    $tn = trim((string) ($srow->tracking_number ?? ''));
                    if ($oid === '' || $tn === '') {
                        continue;
                    }
                    $carrier = trim((string) ($srow->carrier ?? ''));
                    $payload = ['tracking_number' => $tn, 'carrier' => $carrier];
                    $sku = trim((string) ($srow->contribution_sku ?? ''));
                    if ($sku !== '') {
                        $skuKey = $oid.'|'.$sku;
                        if (! isset($byOrderSku[$skuKey])) {
                            $byOrderSku[$skuKey] = $payload;
                        }
                    }
                    if (! isset($byOrder[$oid])) {
                        $byOrder[$oid] = $payload;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return ['by_order' => $byOrder, 'by_order_sku' => $byOrderSku];
    }

    /**
     * Overlay tracking saved locally (shopify_raw_orders cache and pulled label trackings).
     * Reads the database only — does not call the Shopify API.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachShopifyTrackingToOrderRows(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('shopify_raw_orders')) {
            return $rows;
        }

        $needIds = [];
        $needNumbers = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $sid = trim((string) ($row['shopify_order_id'] ?? ''));
            $numericId = $this->shopifyNumericOrderId($sid);
            if ($numericId !== null) {
                $needIds[$numericId] = true;
            }
            foreach (['order_number', 'order_id', 'order_id_api'] as $k) {
                $v = trim((string) ($row[$k] ?? ''));
                if ($v === '') {
                    continue;
                }
                foreach ($this->shopifyTrackingLookupKeys($v) as $key) {
                    $needNumbers[$key] = true;
                }
            }
        }

        if ($needIds === [] && $needNumbers === []) {
            return $rows;
        }

        $byShopifyId = [];
        $byNumber = [];
        try {
            foreach (array_chunk(array_keys($needIds), 400) as $idChunk) {
                $this->indexShopifyRawTrackingHits($idChunk, [], $byShopifyId, $byNumber);
            }
            foreach (array_chunk(array_keys($needNumbers), 400) as $numChunk) {
                $this->indexShopifyRawTrackingHits([], $numChunk, $byShopifyId, $byNumber);
            }
        } catch (\Throwable) {
            return $rows;
        }

        foreach ($rows as &$row) {
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $hit = null;
            $sid = trim((string) ($row['shopify_order_id'] ?? ''));
            $numericId = $this->shopifyNumericOrderId($sid);
            if ($numericId !== null && isset($byShopifyId[$numericId])) {
                $hit = $byShopifyId[$numericId];
            }
            if ($hit === null) {
                foreach (['order_number', 'order_id', 'order_id_api'] as $k) {
                    $v = trim((string) ($row[$k] ?? ''));
                    if ($v === '') {
                        continue;
                    }
                    foreach ($this->shopifyTrackingLookupKeys($v) as $key) {
                        if (isset($byNumber[$key])) {
                            $hit = $byNumber[$key];
                            break 2;
                        }
                    }
                }
            }
            if ($hit === null) {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) === '' && ($hit['tracking_number'] ?? '') !== '') {
                $row['tracking_number'] = $hit['tracking_number'];
            }
            if (trim((string) ($row['tracking_company'] ?? '')) === '' && ! empty($hit['tracking_company'])) {
                $row['tracking_company'] = $hit['tracking_company'];
            }
            if (! empty($hit['fulfillment_status'])) {
                $row['shopify_fulfillment_status'] = $hit['fulfillment_status'];
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Index shopify_raw_orders lines that actually have a tracking number.
     * Line-item grain: a fulfilled Amz row with NULL tracking must not hide a sibling line that has one.
     *
     * @param  list<int>  $orderIds
     * @param  list<string>  $orderNumbers
     * @param  array<int, array{tracking_number: string, tracking_company: ?string, fulfillment_status: ?string}>  $byShopifyId
     * @param  array<string, array{tracking_number: string, tracking_company: ?string, fulfillment_status: ?string}>  $byNumber
     */
    protected function indexShopifyRawTrackingHits(array $orderIds, array $orderNumbers, array &$byShopifyId, array &$byNumber): void
    {
        if ($orderIds === [] && $orderNumbers === []) {
            return;
        }

        $q = DB::table('shopify_raw_orders')
            ->select(['order_id', 'order_number', 'tracking_number', 'tracking_company', 'fulfillment_status'])
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '');
        $q->where(function ($inner) use ($orderIds, $orderNumbers) {
            if ($orderIds !== []) {
                $inner->orWhereIn('order_id', $orderIds);
            }
            if ($orderNumbers !== []) {
                $inner->orWhereIn('order_number', $orderNumbers);
            }
        });

        foreach ($q->get() as $srow) {
            $tn = trim((string) ($srow->tracking_number ?? ''));
            if ($tn === '') {
                continue;
            }
            $payload = [
                'tracking_number' => $tn,
                'tracking_company' => trim((string) ($srow->tracking_company ?? '')) ?: null,
                'fulfillment_status' => strtolower(trim((string) ($srow->fulfillment_status ?? ''))) ?: null,
            ];
            $oid = (int) ($srow->order_id ?? 0);
            if ($oid > 0) {
                $byShopifyId[$oid] = self::preferShopifyTrackingHit($byShopifyId[$oid] ?? null, $payload);
            }
            $num = trim((string) ($srow->order_number ?? ''));
            if ($num !== '') {
                $byNumber[$num] = self::preferShopifyTrackingHit($byNumber[$num] ?? null, $payload);
            }
            foreach ($this->shopifyTrackingLookupKeys($num) as $key) {
                $byNumber[$key] = self::preferShopifyTrackingHit($byNumber[$key] ?? null, $payload);
            }
        }
    }

    /**
     * @param  array{tracking_number?: string, tracking_company?: ?string, fulfillment_status?: ?string}|null  $existing
     * @param  array{tracking_number: string, tracking_company: ?string, fulfillment_status: ?string}  $incoming
     * @return array{tracking_number: string, tracking_company: ?string, fulfillment_status: ?string}
     */
    public static function preferShopifyTrackingHit(?array $existing, array $incoming): array
    {
        if ($existing === null) {
            return $incoming;
        }
        $oldTn = trim((string) ($existing['tracking_number'] ?? ''));
        $newTn = trim((string) ($incoming['tracking_number'] ?? ''));
        if ($oldTn === '' && $newTn !== '') {
            return $incoming;
        }

        return $existing;
    }

    /**
     * @return list<string>
     */
    protected function shopifyTrackingLookupKeys(string $value): array
    {
        $v = trim($value);
        if ($v === '') {
            return [];
        }
        $plain = ltrim($v, '#');
        $compact = preg_replace('/\s+/', '', $plain) ?? $plain;
        $keys = [$v, $plain, '#'.$plain, $compact, '#'.$compact];
        $lower = strtolower($plain);
        if ($plain !== '' && ! str_starts_with($lower, 'amz')) {
            $keys[] = 'Amz'.$plain;
            $keys[] = '#Amz'.$plain;
            $keys[] = 'Amz'.$compact;
            $keys[] = '#Amz'.$compact;
        }
        foreach (['TT-', 'TT2-', 'tiktok-', 'tiktok2-', 'PO-'] as $prefix) {
            if ($plain === '' || str_starts_with(strtolower($plain), strtolower($prefix))) {
                continue;
            }
            $keys[] = $prefix.$plain;
            $keys[] = '#'.$prefix.$plain;
            $keys[] = $prefix.$compact;
            $keys[] = '#'.$prefix.$compact;
        }
        if (preg_match('/^(?:TT2?-|tiktok2?-|PO-)(.+)$/i', $plain, $m) === 1) {
            $tail = trim((string) ($m[1] ?? ''));
            if ($tail !== '') {
                $keys[] = $tail;
                $keys[] = '#'.$tail;
            }
        }

        return array_values(array_unique(array_filter($keys, static fn ($k) => $k !== '')));
    }

    protected function shopifyNumericOrderId(string $shopifyOrderId): ?int
    {
        $sid = trim($shopifyOrderId);
        if ($sid === '') {
            return null;
        }
        if (preg_match('/(\d{6,})$/', $sid, $m) === 1) {
            return (int) $m[1];
        }

        return ctype_digit($sid) ? (int) $sid : null;
    }

    /**
     * Label Created / No Scan rows (cached per request) with carrier shipment_status attached.
     *
     * @return list<array<string, mixed>>
     */
    protected function labelCreatedOrderRows(): array
    {
        if ($this->cachedLabelCreatedRows !== null) {
            return $this->cachedLabelCreatedRows;
        }

        $fromMarketplace = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->fulfilledOrdersQuery($slug), $slug),
            true
        );
        $fromPendingLabeled = [];
        foreach ($this->pendingAlreadyLabeledRows() as $row) {
            $row['status_label'] = 'Label Created';
            $fromPendingLabeled[] = $row;
        }
        $this->cachedLabelCreatedRows = $this->mergeOrderRowsById(
            $this->mergeOrderRowsById($fromMarketplace, $fromPendingLabeled),
            $this->dobaPrepaidLabelOrderRows()
        );

        return $this->cachedLabelCreatedRows;
    }

    /**
     * Same tracking the /sales-order-fulfillment grid already shows, ready to fulfill Shopify.
     *
     * @return list<array{marketplace: string, shopify_order_id: string, tracking: string, carrier: string, sku: string, row_id: int}>
     */
    public function trackingRowsReadyForShopifyPush(int $limit = 250): array
    {
        $limit = max(1, min(800, $limit));
        $out = [];
        $seen = [];
        foreach ($this->labelCreatedOrderRows() as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tn = trim((string) ($row['tracking_number'] ?? ''));
            if (! $this->looksLikeCarrierTrackingNumber($tn)) {
                continue;
            }
            $sid = trim((string) ($row['shopify_order_id'] ?? ''));
            if ($sid === '' || str_starts_with($sid, 'manual')) {
                continue;
            }
            $key = strtolower($sid.'|'.strtoupper(preg_replace('/\s+/', '', $tn) ?? $tn));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'marketplace' => strtolower(trim((string) ($row['mm_slug'] ?? ''))),
                'shopify_order_id' => $sid,
                'tracking' => strtoupper(preg_replace('/\s+/', '', $tn) ?? $tn),
                'carrier' => trim((string) ($row['tracking_company'] ?? '')) ?: 'Other',
                'sku' => trim((string) ($row['sku'] ?? '')),
                'row_id' => (int) ($row['row_id'] ?? $row['show_id'] ?? 0),
            ];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    protected function carrierStatusHasLeftLabelCreated(?string $shipmentStatus): bool
    {
        return in_array((string) $shipmentStatus, [
            ShipmentTrackingService::STATUS_IN_TRANSIT,
            ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
            ShipmentTrackingService::STATUS_PICKUP,
            ShipmentTrackingService::STATUS_DELIVERED,
        ], true);
    }

    /**
     * Carrier still has only the label: it is waiting for the package, not moving it.
     * A blank status counts only while the order is new. Older blanks are a missed
     * status refresh, not a confirmed "awaiting shipment".
     *
     * @param  array<string, mixed>  $row
     */
    protected function carrierIsAwaitingShipment(array $row): bool
    {
        if (! $this->rowHasSofTrackingNumber($row)) {
            return false;
        }
        if ($this->rowLooksDelivered($row) || $this->carrierStatusHasLeftLabelCreated($row['shipment_status'] ?? null)) {
            return false;
        }

        $status = trim((string) ($row['shipment_status'] ?? ''));
        $detail = strtolower(trim((string) ($row['shipment_status_detail'] ?? '')));
        if (ShipmentTrackingService::isUnusableProviderFailure($detail)) {
            return false;
        }

        if (in_array($status, [
            ShipmentTrackingService::STATUS_INFO_RECEIVED,
            ShipmentTrackingService::STATUS_PENDING,
        ], true)) {
            return true;
        }

        if ($status === ShipmentTrackingService::STATUS_EXCEPTION
            && (str_contains($detail, 'not received the package') || str_contains($detail, 'has not received'))
        ) {
            return true;
        }

        if ($status === '') {
            return ! $this->rowIsOlderThanHours($row, 36);
        }

        return false;
    }

    /**
     * True when the order date is within the last 24 hours (Eastern).
     * Date-only values are treated as the start of that EST/EDT day.
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowIsWithinLast24Hours(array $row): bool
    {
        $raw = trim((string) ($row['order_date'] ?? ''));
        if ($raw === '') {
            $raw = trim((string) ($row['updated_at'] ?? ''));
        }
        if ($raw === '') {
            return true;
        }

        try {
            $tz = $this->sofTimezone();
            $dt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1
                ? Carbon::createFromFormat('Y-m-d', $raw, $tz)->startOfDay()
                : Carbon::parse($raw, $tz)->timezone($tz);

            return $dt->gte(now($tz)->subHours(24));
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * True when the order date (else updated_at) is older than $hours (Eastern).
     *
     * @param  array<string, mixed>  $row
     */
    /**
     * Orders older than $hours first, oldest order date at the top of that group.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function pinOrdersOlderThanHours(array $rows, int $hours): array
    {
        usort($rows, function (array $a, array $b) use ($hours): int {
            $aLate = $this->rowIsOlderThanHours($a, $hours) ? 1 : 0;
            $bLate = $this->rowIsOlderThanHours($b, $hours) ? 1 : 0;
            if ($aLate !== $bLate) {
                return $bLate <=> $aLate;
            }
            $ak = (string) ($a['order_date'] ?? '');
            $bk = (string) ($b['order_date'] ?? '');
            if ($ak === '' || $bk === '') {
                return ($ak === '' ? 1 : 0) <=> ($bk === '' ? 1 : 0);
            }

            return strcmp($ak, $bk);
        });

        return array_values($rows);
    }

    protected function rowIsOlderThanHours(array $row, int $hours): bool
    {
        $raw = trim((string) ($row['order_date'] ?? ''));
        if ($raw === '') {
            $raw = trim((string) ($row['updated_at'] ?? ''));
        }
        if ($raw === '') {
            return false;
        }

        try {
            $tz = $this->sofTimezone();
            $dt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1
                ? Carbon::createFromFormat('Y-m-d', $raw, $tz)->startOfDay()
                : Carbon::parse($raw, $tz)->timezone($tz);

            return $dt->lt(now($tz)->subHours($hours));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * In Transit: scan-pending (no carrier scan) for more than 36 hours — flag and pin to top.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function annotateInTransitScanPendingAlerts(array $rows): array
    {
        foreach ($rows as &$row) {
            $scanPending = ! $this->carrierStatusHasLeftLabelCreated($row['shipment_status'] ?? null);
            $row['scan_pending_over_36h'] = ($scanPending && $this->rowIsOlderThanHours($row, 36)) ? 1 : 0;
        }
        unset($row);

        usort($rows, static function (array $a, array $b): int {
            $ak = (string) ($a['order_date'] ?? '');
            $bk = (string) ($b['order_date'] ?? '');
            if ($ak === '' || $bk === '') {
                return ($ak === '' ? 1 : 0) <=> ($bk === '' ? 1 : 0);
            }

            return strcmp($ak, $bk);
        });

        return array_values($rows);
    }

    /**
     * Label Created, carrier has not scanned yet (with or without a tracking number).
     *
     * @return list<array<string, mixed>>
     */
    protected function labelCreatedLabeledRows(): array
    {
        return array_values(array_filter(
            $this->labelCreatedOrderRows(),
            fn (array $r) => ! $this->carrierStatusHasLeftLabelCreated($r['shipment_status'] ?? null)
                && ! $this->rowDisplayedAsInTransit($r)
        ));
    }

    /**
     * Label Created / No Tracking: labeled, not scanned, no carrier tracking number.
     *
     * @return list<array<string, mixed>>
     */
    protected function labelCreatedNoTrackingRows(): array
    {
        $ignored = $this->gofoEmptyOnceIgnoredIds();

        $labeled = array_values(array_filter(
            $this->labelCreatedLabeledRows(),
            function (array $r) use ($ignored): bool {
                if ($this->rowHasSofTrackingNumber($r)) {
                    return false;
                }
                $id = trim((string) ($r['id'] ?? ''));

                return $id === '' || ! isset($ignored[$id]);
            }
        ));

        // Shipped / in-transit marketplace rows with no tracking number
        // (Best Buy SHIPPED and the same) belong here, not on Recd/Transit.
        return $this->mergeOrderRowsById($labeled, $this->rowsMissingSofTracking($this->recdTransitCandidateRows()));
    }

    /**
     * Shopify-fulfilled orders with no tracking number cannot be found on GOFO:
     * GOFO's orderNo is the GFUS waybill, and 4Seller has no API to translate
     * the marketplace id. Record the current set once and leave them out of
     * Label Created / No Tracking and out of later GOFO pulls.
     *
     * @return array{success: bool, message: string, matched: int, written: int, already?: bool}
     */
    public function ignoreShopifyFulfilledEmptyTrackingOnce(): array
    {
        if (! Schema::hasTable('sof_shipment_status_overrides') || ! Schema::hasTable('shopify_raw_orders')) {
            return [
                'success' => false,
                'message' => 'Required tables are missing.',
                'matched' => 0,
                'written' => 0,
            ];
        }

        $already = DB::table('sof_shipment_status_overrides')
            ->where('mm_slug', self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG)
            ->where('order_key', self::SOF_GOFO_EMPTY_ONCE_SENTINEL_KEY)
            ->exists();
        if ($already) {
            return [
                'success' => true,
                'message' => 'Already ignored the Shopify-fulfilled empty-tracking set once.',
                'matched' => 0,
                'written' => 0,
                'already' => true,
            ];
        }

        $rows = array_values(array_filter(
            $this->labelCreatedLabeledRows(),
            fn (array $r): bool => ! $this->rowHasSofTrackingNumber($r)
        ));
        $shopifyIds = [];
        foreach ($rows as $row) {
            $sid = $this->shopifyNumericOrderId(trim((string) ($row['shopify_order_id'] ?? '')));
            if ($sid !== null) {
                $shopifyIds[$sid] = true;
            }
        }

        $fulfilledEmpty = [];
        foreach (array_chunk(array_keys($shopifyIds), 500) as $chunk) {
            $lines = DB::table('shopify_raw_orders')
                ->whereIn('order_id', $chunk)
                ->get(['order_id', 'fulfillment_status', 'tracking_number']);
            $byOrder = [];
            foreach ($lines as $line) {
                $byOrder[(int) $line->order_id][] = $line;
            }
            foreach ($byOrder as $orderId => $orderLines) {
                $fulfilled = false;
                $hasTracking = false;
                foreach ($orderLines as $line) {
                    $ff = strtolower(trim((string) ($line->fulfillment_status ?? '')));
                    if (in_array($ff, ['fulfilled', 'partial', 'partially_fulfilled'], true)) {
                        $fulfilled = true;
                    }
                    if (trim((string) ($line->tracking_number ?? '')) !== '') {
                        $hasTracking = true;
                    }
                }
                if ($fulfilled && ! $hasTracking) {
                    $fulfilledEmpty[$orderId] = true;
                }
            }
        }

        $now = now();
        $written = 0;
        foreach ($rows as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $sid = $this->shopifyNumericOrderId(trim((string) ($row['shopify_order_id'] ?? '')));
            if ($id === '' || $sid === null || ! isset($fulfilledEmpty[$sid])) {
                continue;
            }
            DB::table('sof_shipment_status_overrides')->updateOrInsert(
                [
                    'mm_slug' => self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG,
                    'order_key' => self::SOF_GOFO_EMPTY_ONCE_KEY_PREFIX.$id,
                ],
                [
                    'order_id' => mb_substr((string) ($row['order_id'] ?? ''), 0, 128) ?: null,
                    'shipment_status' => '',
                    'shipment_status_detail' => 'One-time: Shopify fulfilled, tracking empty, GOFO has no lookup by marketplace id.',
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
            $written++;
        }

        DB::table('sof_shipment_status_overrides')->updateOrInsert(
            [
                'mm_slug' => self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG,
                'order_key' => self::SOF_GOFO_EMPTY_ONCE_SENTINEL_KEY,
            ],
            [
                'order_id' => null,
                'shipment_status' => '',
                'shipment_status_detail' => 'Sentinel: ignored '.$written.' Shopify-fulfilled empty-tracking order(s) once.',
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
        $this->gofoEmptyOnceIgnoredIds = null;
        $this->forgetSofOrderRowCaches();

        return [
            'success' => true,
            'message' => 'Ignored '.$written.' Shopify-fulfilled order(s) with empty tracking. This will not run again.',
            'matched' => count($fulfilledEmpty),
            'written' => $written,
        ];
    }

    /**
     * @return array<string, true>
     */
    protected function gofoEmptyOnceIgnoredIds(): array
    {
        if ($this->gofoEmptyOnceIgnoredIds !== null) {
            return $this->gofoEmptyOnceIgnoredIds;
        }
        $ids = [];
        if (! Schema::hasTable('sof_shipment_status_overrides')) {
            return $this->gofoEmptyOnceIgnoredIds = $ids;
        }
        $prefix = self::SOF_GOFO_EMPTY_ONCE_KEY_PREFIX;
        $keys = DB::table('sof_shipment_status_overrides')
            ->where('mm_slug', self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG)
            ->where('order_key', 'like', $prefix.'%')
            ->where('order_key', '!=', self::SOF_GOFO_EMPTY_ONCE_SENTINEL_KEY)
            ->pluck('order_key');
        foreach ($keys as $key) {
            $id = substr((string) $key, strlen($prefix));
            if ($id !== '') {
                $ids[$id] = true;
            }
        }

        return $this->gofoEmptyOnceIgnoredIds = $ids;
    }

    /**
     * Label Created / No Scan: tracking is present and the carrier is still
     * awaiting the shipment (label only — no pickup scan).
     *
     * @return list<array<string, mixed>>
     */
    protected function labelCreatedNoScanRows(): array
    {
        $labeled = $this->labelCreatedLabeledRows();
        $awaiting = array_values(array_filter(
            $labeled,
            fn (array $r) => $this->carrierIsAwaitingShipment($r)
        ));
        // Prepaid Doba labels belong here until a real status moves them.
        $prepaidLabels = array_values(array_filter(
            $labeled,
            fn (array $r) => ! empty($r['doba_prepaid_label'])
                && ! $this->rowLooksDelivered($r)
                && ! $this->rowDisplayedAsInTransit($r)
        ));

        return $this->mergeOrderRowsById(
            $this->mergeOrderRowsById($awaiting, $prepaidLabels),
            $this->invoicedTrackedForNoScan()
        );
    }

    /**
     * Open Prepaid Doba orders. They stay on the Prepaid tab and also start on
     * Label Created / No Scan. In Transit, Delivered, and carrier scans use the
     * same movement rules as every other order.
     *
     * @return list<array<string, mixed>>
     */
    protected function dobaPrepaidLabelOrderRows(): array
    {
        $rows = $this->collectOrderRows(
            fn (string $slug) => $slug === 'doba'
                ? $this->scopedToLast30Days($this->dobaPrepaidLabelOrdersQuery(), 'doba')
                : null,
            true
        );

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$this->marketplaceOrderDedupeKey($row)][] = $row;
        }

        $out = [];
        foreach ($grouped as $lines) {
            $row = $this->mergeMarketplaceOrderLines($lines);
            $row['doba_prepaid_label'] = true;
            $row['has_shipping_label'] = true;
            if (! $this->carrierStatusHasLeftLabelCreated($row['shipment_status'] ?? null)
                && ! $this->rowLooksDelivered($row)
            ) {
                $row['status_label'] = 'Label Created';
            }
            $out[] = $row;
        }

        return $out;
    }

    protected function dobaPrepaidLabelOrdersQuery(): ?Builder
    {
        $base = $this->allOrdersQuery('doba');
        if ($base === null || ! Schema::hasColumn('doba_daily_data', 'order_type')) {
            return null;
        }

        $base->whereRaw('LOWER(TRIM(COALESCE(order_type, \'\'))) = ?', [self::DOBA_PREPAID_ORDER_TYPE])
            ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%CANCEL%'])
            ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%REFUND%'])
            ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT LIKE ?", ['%VOID%'])
            ->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) NOT IN (?, ?)", ['COMPLETED', 'DELIVERED'])
            ->whereRaw('NOT ('.$this->dobaInTransitStatusSql().')');

        if (Schema::hasTable('doba_warehouse_ships') && Schema::hasColumn('doba_daily_data', 'order_no')) {
            $base->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('doba_warehouse_ships')
                    ->whereColumn('doba_warehouse_ships.order_no', 'doba_daily_data.order_no');
            });
        }

        return $base;
    }

    /**
     * @return array{no_tracking_count: int, no_scan_count: int}
     */
    protected function labelCreatedSplitCounts(): array
    {
        return [
            'no_tracking_count' => count($this->labelCreatedNoTrackingRows()),
            'no_scan_count' => count($this->labelCreatedNoScanRows()),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function rowHasSofTrackingNumber(array $row): bool
    {
        $tn = trim((string) ($row['tracking_number'] ?? ''));
        if ($tn === '' || $this->trackingValueIsPlaceholder($tn)) {
            return false;
        }
        if ($this->looksLikeCarrierTrackingNumber($tn)) {
            return true;
        }

        // The Tracking column turns green for any saved number. Those rows are
        // not "no tracking", even when the number is longer than the old pattern.
        $compact = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', $tn));
        if ($compact === '' || strlen($compact) < 8) {
            return false;
        }
        if (preg_match('/^\d{3}\d{7}\d{7}$/', $compact) === 1) {
            return false;
        }

        return true;
    }

    protected function trackingValueIsPlaceholder(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['—', '-', 'n/a', 'na', 'none', 'null'], true);
    }

    /**
     * Older labeled rows used to be forced into In Transit after 24 hours.
     * Keep them on Label Created / No Scan until the carrier actually scans.
     *
     * @return list<array<string, mixed>>
     */
    protected function labelCreatedAssumedScannedRows(): array
    {
        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $base
     * @param  list<array<string, mixed>>  $extra
     * @return list<array<string, mixed>>
     */
    protected function mergeOrderRowsById(array $base, array $extra): array
    {
        $byId = [];
        foreach ($base as $row) {
            $byId[(string) ($row['id'] ?? '')] = $row;
        }
        foreach ($extra as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '' || isset($byId[$id])) {
                continue;
            }
            $byId[$id] = $row;
        }

        return array_values($byId);
    }

    /**
     * Overlay carrier shipment_status onto order rows that already have a tracking number.
     * Matches by tracking number from carrier_tracking_statuses (channel trackings — no Shopify API).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachShipmentStatusToOrderRows(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        $trackingKeys = [];
        foreach ($rows as $row) {
            $tn = strtoupper(preg_replace('/\s+/', '', (string) ($row['tracking_number'] ?? '')) ?? '');
            if ($tn !== '' && $this->looksLikeCarrierTrackingNumber($tn)) {
                $trackingKeys[$tn] = true;
            }
        }

        if ($trackingKeys === []) {
            return $rows;
        }

        $byTracking = [];
        $keys = array_keys($trackingKeys);

        try {
            if (Schema::hasTable('carrier_tracking_statuses')) {
                foreach (array_chunk($keys, 500) as $chunk) {
                    $query = DB::table('carrier_tracking_statuses')
                        ->select(['tracking_number', 'shipment_status', 'shipment_status_detail', 'carrier'])
                        ->whereNotNull('shipment_status')
                        ->where('shipment_status', '!=', '')
                        ->whereIn('tracking_number', $chunk);
                    foreach ($query->get() as $srow) {
                        $status = trim((string) ($srow->shipment_status ?? ''));
                        if ($status === '') {
                            continue;
                        }
                        $tn = strtoupper(preg_replace('/\s+/', '', (string) ($srow->tracking_number ?? '')) ?? '');
                        if ($tn === '') {
                            continue;
                        }
                        $byTracking[$tn] = [
                            'shipment_status' => $status,
                            'shipment_status_detail' => $srow->shipment_status_detail ?? null,
                            'tracking_company' => $srow->carrier ?? null,
                        ];
                    }
                }
            }
        } catch (\Throwable) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $tn = strtoupper(preg_replace('/\s+/', '', (string) ($row['tracking_number'] ?? '')) ?? '');
            $match = ($tn !== '' && $this->looksLikeCarrierTrackingNumber($tn) && isset($byTracking[$tn]))
                ? $byTracking[$tn]
                : null;
            if ($match === null) {
                $kept = trim((string) ($row['shipment_status'] ?? ''));
                if ($kept !== '') {
                    $carrierLabel = $this->carrierShipmentStatusLabel($kept);
                    if ($carrierLabel !== null) {
                        $row['status_label'] = $carrierLabel;
                    }
                }
                continue;
            }

            $row['shipment_status'] = $match['shipment_status'];
            $row['shipment_status_detail'] = $match['shipment_status_detail'];
            if (trim((string) ($row['tracking_company'] ?? '')) === '') {
                $fromStatus = trim((string) ($match['tracking_company'] ?? ''));
                if ($fromStatus !== '') {
                    $row['tracking_company'] = $fromStatus;
                }
            }

            $carrierLabel = $this->carrierShipmentStatusLabel((string) $match['shipment_status']);
            if ($carrierLabel !== null) {
                $row['status_label'] = $carrierLabel;
            }
        }
        unset($row);

        return $rows;
    }

    protected function looksLikeCarrierTrackingNumber(string $value): bool
    {
        $v = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', $value));
        if ($this->trackingTokenLooksLikeCarrier($v)) {
            return true;
        }

        foreach (preg_split('/[\s,;\/|]+/', strtoupper($value)) ?: [] as $part) {
            $token = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', (string) $part));
            if ($token !== '' && $token !== $v && $this->trackingTokenLooksLikeCarrier($token)) {
                return true;
            }
        }

        return false;
    }

    protected function trackingTokenLooksLikeCarrier(string $v): bool
    {
        if ($v === '' || strlen($v) < 8) {
            return false;
        }
        // Marketplace order ids (111-1234567-1234567) are not tracking numbers.
        if (preg_match('/^\d{3}\d{7}\d{7}$/', $v) === 1) {
            return false;
        }

        // UPS
        if (preg_match('/^1Z[A-Z0-9]{16}$/', $v) === 1) {
            return true;
        }
        // USPS IMpb (22) and the same number with a 420 ZIP routing prefix (30–34).
        if (preg_match('/^\d{12,34}$/', $v) === 1) {
            return true;
        }
        // International / other alphanumeric tracking (exclude pure short numeric ids)
        if (preg_match('/^[A-Z0-9]{10,40}$/', $v) === 1 && preg_match('/[A-Z]/', $v) === 1) {
            return true;
        }

        return false;
    }

    public const SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG = '_system';

    public const SOF_ONE_TIME_NO_TRACKING_SENTINEL_KEY = 'in_transit_no_tracking_v1';

    /** One-time: Shopify fulfilled + empty tracking are not queried on GOFO again. */
    public const SOF_GOFO_EMPTY_ONCE_SENTINEL_KEY = 'gofo_shopify_fulfilled_empty_v1';

    public const SOF_GOFO_EMPTY_ONCE_KEY_PREFIX = 'gofo_empty_once:';

    /**
     * Overlay one-time / manual SOF shipment statuses (including orders with no tracking).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachSofShipmentOverridesToOrderRows(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('sof_shipment_status_overrides')) {
            return $rows;
        }

        $keys = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $keys[$id] = true;
            }
        }
        if ($keys === []) {
            return $rows;
        }

        $byKey = [];
        try {
            foreach (array_chunk(array_keys($keys), 500) as $chunk) {
                $query = DB::table('sof_shipment_status_overrides')
                    ->whereIn('order_key', $chunk)
                    ->where('mm_slug', '!=', self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG);
                foreach ($query->get() as $orow) {
                    $key = trim((string) ($orow->order_key ?? ''));
                    if ($key === '') {
                        continue;
                    }
                    $byKey[$key] = $orow;
                }
            }
        } catch (\Throwable) {
            return $rows;
        }

        if ($byKey === []) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $key = trim((string) ($row['id'] ?? ''));
            $orow = $byKey[$key] ?? null;
            if ($orow === null) {
                continue;
            }
            $status = trim((string) ($orow->shipment_status ?? ''));
            if ($status === '') {
                continue;
            }
            $row['shipment_status'] = $status;
            $detail = trim((string) ($orow->shipment_status_detail ?? ''));
            if ($detail !== '') {
                $row['shipment_status_detail'] = $detail;
            }
            $carrierLabel = $this->carrierShipmentStatusLabel($status);
            if ($carrierLabel !== null) {
                $row['status_label'] = $carrierLabel;
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function excludeCarrierDeliveredRows(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => ! $this->rowLooksDelivered($r)
        ));
    }

    /**
     * Visible status is Delivered (carrier or marketplace). Those rows belong on the Delivered tab only.
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowDisplayedAsDelivered(array $row): bool
    {
        if (strtolower(trim((string) ($row['status_label'] ?? ''))) === 'delivered') {
            return true;
        }
        if (strtolower(trim((string) ($row['shipment_status'] ?? ''))) === strtolower(ShipmentTrackingService::STATUS_DELIVERED)) {
            return true;
        }

        $mp = strtolower(str_replace([' ', '-', '_'], '', trim((string) ($row['status'] ?? ''))));

        return $mp === 'delivered';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function excludeDisplayedDeliveredRows(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => ! $this->rowDisplayedAsDelivered($r)
        ));
    }

    /**
     * Visible status is In Transit. Those rows belong on Recd/Transit.
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowDisplayedAsInTransit(array $row): bool
    {
        if ($this->rowDisplayedAsDelivered($row)) {
        return false;
        }
        if (strtolower(trim((string) ($row['status_label'] ?? ''))) === 'in transit') {
            return true;
        }
        if (strtolower(trim((string) ($row['shipment_status'] ?? ''))) === strtolower(ShipmentTrackingService::STATUS_IN_TRANSIT)) {
            return true;
        }

        $mp = strtolower(str_replace([' ', '-', '_'], '', trim((string) ($row['status'] ?? ''))));

        return $mp === 'intransit';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function excludeDisplayedInTransitRows(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => ! $this->rowDisplayedAsInTransit($r)
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function onlyCarrierDeliveredRows(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => $this->rowLooksDelivered($r)
        ));
    }

    /**
     * Carrier Delivered, marketplace delivered/completed, or USPS/UPS/FedEx
     * with no real scan after 5 days (USPS MID failures never get a scan).
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowLooksDelivered(array $row): bool
    {
        $status = strtolower(trim((string) ($row['shipment_status'] ?? '')));
        if ($status === strtolower(ShipmentTrackingService::STATUS_DELIVERED)) {
            return true;
        }

        $detail = strtolower(trim((string) ($row['shipment_status_detail'] ?? '')));
        if ($detail !== ''
            && str_contains($detail, 'delivered')
            && ! ShipmentTrackingService::isUnusableProviderFailure($detail)
        ) {
            return true;
        }

        $mp = strtolower(str_replace([' ', '-'], '_', trim((string) ($row['status'] ?? ''))));
        if (in_array($mp, [
            'delivered',
            'completed',
            'received',
            'finish',
            'buyer_accept_goods',
            'trade_finished',
            'partially_delivered',
        ], true)) {
            return true;
        }

        return $this->rowIsAssumedDeliveredDomestic($row);
    }

    /**
     * Domestic last-mile tracking that never got a real carrier event (empty /
     * Exception / NotFound, including USPS MID unauthorized) after 5 days.
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowIsAssumedDeliveredDomestic(array $row): bool
    {
        if ($this->carrierStatusHasLeftLabelCreated($row['shipment_status'] ?? null)) {
            return false;
        }
        if (trim((string) ($row['tracking_number'] ?? '')) === '') {
            return false;
        }
        if (! $this->rowLooksLikeDomesticParcel($row)) {
            return false;
        }

        return $this->rowIsOlderThanHours($row, 5 * 24);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function rowLooksLikeDomesticParcel(array $row): bool
    {
        $company = strtolower((string) ($row['tracking_company'] ?? ''));
        if (str_contains($company, 'usps') || str_contains($company, 'ups') || str_contains($company, 'fedex')) {
            return true;
        }

        $tn = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', (string) ($row['tracking_number'] ?? '')));
        if ($tn === '') {
            return false;
        }
        if (preg_match('/^1Z[A-Z0-9]{16}$/', $tn) === 1) {
            return true;
        }
        if (preg_match('/^9\d{21}$/', $tn) === 1) {
            return true;
        }
        if (preg_match('/^\d{12,15}$/', $tn) === 1 && str_contains($company, 'fedex')) {
            return true;
        }

        return false;
    }

    /**
     * Marketplace In Transit query rows (Doba / PP / Macy / Best Buy), last 30 days.
     *
     * @return list<array<string, mixed>>
     */
    protected function inTransitMarketplaceOrderRows(): array
    {
        return $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->inTransitOrdersQuery($slug), $slug),
            true
        );
    }

    /**
     * Full In Transit tab membership before Delivered-override filtering.
     *
     * @return list<array<string, mixed>>
     */
    protected function inTransitOrderRows(): array
    {
        $rows = $this->inTransitMarketplaceOrderRows();
        $fromCarrier = array_values(array_filter(
            $this->labelCreatedOrderRows(),
            function (array $r) {
                if ($this->rowDisplayedAsInTransit($r)) {
                    return true;
                }
                $s = (string) ($r['shipment_status'] ?? '');

                return in_array($s, [
                    ShipmentTrackingService::STATUS_IN_TRANSIT,
                    ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
                    ShipmentTrackingService::STATUS_PICKUP,
                ], true);
            }
        ));
        $fromOlderLabels = $this->labelCreatedAssumedScannedRows();

        return $this->mergeOrderRowsById(
            $this->mergeOrderRowsById(
                $this->mergeOrderRowsById($rows, $fromCarrier),
                $fromOlderLabels
            ),
            $this->mergeOrderRowsById($this->receivedByCarrierOrderRows(), $this->invoicedTrackedForInTransit())
        );
    }

    /**
     * ONE-TIME: persist Delivered for current In Transit rows that have no tracking ID.
     *
     * @return array{success: bool, message: string, matched?: int, written?: int, dry_run?: bool}
     */
    public function markInTransitNoTrackingDeliveredOnce(bool $dryRun = false, bool $force = false): array
    {
        if (! Schema::hasTable('sof_shipment_status_overrides')) {
            return [
                'success' => false,
                'message' => 'sof_shipment_status_overrides table missing — run migrations.',
            ];
        }

        $already = DB::table('sof_shipment_status_overrides')
            ->where('mm_slug', self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG)
            ->where('order_key', self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_KEY)
            ->exists();
        if ($already && ! $force) {
            return [
                'success' => false,
                'message' => 'Already ran once. In Transit rows without tracking were marked Delivered. Use --force only if you intend to mark the current set again.',
                'matched' => 0,
                'written' => 0,
            ];
        }

        $this->forgetSofOrderRowCaches();
        $rows = $this->inTransitOrderRows();
        $targets = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $key = trim((string) ($row['id'] ?? ''));
            $slug = trim((string) ($row['mm_slug'] ?? ''));
            if ($key === '' || $slug === '') {
                continue;
            }
            $targets[] = $row;
        }

        if ($dryRun) {
            return [
                'success' => true,
                'message' => 'Dry run: '.count($targets).' In Transit row(s) with no tracking would be marked Delivered.',
                'matched' => count($targets),
                'written' => 0,
                'dry_run' => true,
            ];
        }

        $now = now();
        $written = 0;
        foreach ($targets as $row) {
            DB::table('sof_shipment_status_overrides')->updateOrInsert(
                [
                    'mm_slug' => (string) $row['mm_slug'],
                    'order_key' => (string) $row['id'],
                ],
                [
                    'order_id' => mb_substr((string) ($row['order_id'] ?? $row['order_id_api'] ?? ''), 0, 128) ?: null,
                    'shipment_status' => ShipmentTrackingService::STATUS_DELIVERED,
                    'shipment_status_detail' => 'One-time: In Transit with no tracking → Delivered',
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
            $written++;
        }

        DB::table('sof_shipment_status_overrides')->updateOrInsert(
            [
                'mm_slug' => self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_SLUG,
                'order_key' => self::SOF_ONE_TIME_NO_TRACKING_SENTINEL_KEY,
            ],
            [
                'order_id' => null,
                'shipment_status' => ShipmentTrackingService::STATUS_DELIVERED,
                'shipment_status_detail' => 'Sentinel: one-time In Transit no-tracking mark completed ('.$written.' rows).',
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        $this->forgetSofOrderRowCaches();

        return [
            'success' => true,
            'message' => 'Marked '.$written.' In Transit order(s) with no tracking as Delivered. This will not run again.',
            'matched' => count($targets),
            'written' => $written,
            'dry_run' => false,
        ];
    }

    /**
     * Marketplace-status pending rows (UNSHIPPED / NOT_STARTED / …) with tracking overlay.
     *
     * @return list<array<string, mixed>>
     */
    protected function pendingMarketplaceOrderRows(): array
    {
        if ($this->cachedPendingRows !== null) {
            return $this->cachedPendingRows;
        }

        $this->cachedPendingRows = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->pendingOrdersQuery($slug), $slug),
            false
        );

        return $this->cachedPendingRows;
    }

    /**
     * True when the warehouse already created a label (Veeqo/GOFO tracking, packing slip, or Shopify fulfilled).
     *
     * @param  array<string, mixed>  $row
     */
    protected function rowHasLabelTracking(array $row): bool
    {
        if (! empty($row['has_shipping_label'])) {
            return true;
        }

        $tn = trim((string) ($row['tracking_number'] ?? ''));
        if ($tn !== '' && $this->looksLikeCarrierTrackingNumber($tn)) {
            return true;
        }

        $status = (string) ($row['shipment_status'] ?? '');
        if ($this->carrierStatusHasLeftLabelCreated($status)
            || $status === ShipmentTrackingService::STATUS_INFO_RECEIVED
        ) {
            return true;
        }

        $mpStatus = strtoupper(str_replace([' ', '-'], '_', trim((string) ($row['status'] ?? ''))));
        if (in_array($mpStatus, ['AWAITING_COLLECTION', 'PARTIALLY_SHIPPING', 'PARTIALLY_SHIPPED'], true)) {
            return true;
        }

        $ff = strtolower(trim((string) ($row['shopify_fulfillment_status'] ?? '')));
        if (in_array($ff, ['fulfilled', 'partial', 'partially_fulfilled'], true)) {
            return true;
        }

        // Already pushed to Shopify and the Shopify copy is no longer unfulfilled.
        $import = strtolower(trim((string) ($row['import_status'] ?? '')));
        if (
            in_array($import, ['imported', 'success', 'pushed'], true)
            && trim((string) ($row['shopify_order_id'] ?? '')) !== ''
            && $ff !== ''
            && ! in_array($ff, ['unfulfilled', 'null', 'none'], true)
        ) {
            return true;
        }

        return false;
    }

    /**
     * True when marketplace status / payload says the order was cancelled (or voided).
     *
     * @param  array<string, mixed>  $normalized
     */
    protected function normalizedOrderIsCancelled(string $slug, array $normalized): bool
    {
        foreach (['status', 'import_status'] as $key) {
            if ($this->statusTextLooksCancelled((string) ($normalized[$key] ?? ''))) {
                return true;
            }
        }

        return $this->payloadLooksCancelled($normalized['raw_payload'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function orderRowIsCancelled(array $row): bool
    {
        if (! empty($row['is_cancelled'])) {
            return true;
        }

        foreach (['status', 'status_label', 'import_status'] as $key) {
            if ($this->statusTextLooksCancelled((string) ($row[$key] ?? ''))) {
                return true;
            }
        }

        return $this->payloadLooksCancelled($row['raw_payload'] ?? null);
    }

    protected function statusTextLooksCancelled(string $raw): bool
    {
        return SofOrderCancelDetector::statusLooksCancelled($raw);
    }

    protected function payloadLooksCancelled(mixed $payload): bool
    {
        return SofOrderCancelDetector::payloadLooksCancelled($payload);
    }

    /**
     * Still waiting on the warehouse — marketplace unfulfilled and no tracking number yet.
     * One row per marketplace order (Faire/Temu/TikTok store one DB row per SKU line).
     *
     * @return list<array<string, mixed>>
     */
    protected function warehousePendingOrderRows(): array
    {
        return $this->uniqueMarketplaceOrdersMatching(
            $this->pendingMarketplaceOrderRows(),
            false
        );
    }

    /**
     * Marketplace still says pending, but a label/tracking already exists.
     *
     * @return list<array<string, mixed>>
     */
    protected function pendingAlreadyLabeledRows(): array
    {
        return $this->uniqueMarketplaceOrdersMatching(
            $this->pendingMarketplaceOrderRows(),
            true
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function marketplaceOrderDedupeKey(array $row): string
    {
        $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
        $oid = strtolower(trim((string) (
            $row['order_id_api']
            ?? $row['order_id']
            ?? $row['order_number']
            ?? ''
        )));
        if ($oid === '') {
            $oid = strtolower(trim((string) ($row['id'] ?? '')));
        }

        return $slug.'|'.$oid;
    }

    /**
     * Collapse SKU lines into one SOF row per marketplace order.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function uniqueMarketplaceOrdersMatching(array $rows, bool $requireLabel): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $groups[$this->marketplaceOrderDedupeKey($row)][] = $row;
        }

        $out = [];
        foreach ($groups as $lines) {
            $anyLabel = false;
            $allCancelled = true;
            foreach ($lines as $line) {
                if ($this->rowHasLabelTracking($line)) {
                    $anyLabel = true;
                }
                if (! $this->orderRowIsCancelled($line)) {
                    $allCancelled = false;
                }
            }
            if ($allCancelled) {
                continue;
            }
            if ($requireLabel !== $anyLabel) {
                continue;
            }
            $out[] = $this->mergeMarketplaceOrderLines($lines);
        }

        return array_values($out);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    protected function mergeMarketplaceOrderLines(array $lines): array
    {
        $base = $lines[0];
        $qty = 0;
        $amount = 0.0;
        $hasAmount = false;
        $skus = [];
        foreach ($lines as $line) {
            $qty += max(0, (int) ($line['quantity'] ?? 0));
            if (isset($line['amount']) && is_numeric($line['amount'])) {
                $amount += (float) $line['amount'];
                $hasAmount = true;
            }
            foreach ($this->rowLookupSkus($line) as $sku) {
                $skus[$sku] = true;
            }
            if (
                trim((string) ($base['tracking_number'] ?? '')) === ''
                && trim((string) ($line['tracking_number'] ?? '')) !== ''
            ) {
                $base['tracking_number'] = $line['tracking_number'];
                if (trim((string) ($line['tracking_company'] ?? '')) !== '') {
                    $base['tracking_company'] = $line['tracking_company'];
                }
            }
            if (! empty($line['has_shipping_label'])) {
                $base['has_shipping_label'] = true;
            }
        }
        $skuList = array_keys($skus);
        $firstSku = (string) ($skuList[0] ?? $base['sku'] ?? '');
        if (count($skuList) > 1) {
            $firstSku .= ' +'.(count($skuList) - 1);
        }
        if ($firstSku !== '') {
            $base['sku'] = $firstSku;
        }
        $base['quantity'] = $qty > 0 ? $qty : max(1, (int) ($base['quantity'] ?? 1));
        if ($hasAmount) {
            $base['amount'] = $amount;
        }

        return $base;
    }

    /**
     * Pending + Label Created rows that still need a Veeqo/GOFO tracking lookup.
     *
     * @return list<array<string, mixed>>
     */
    protected function missingLabelTrackingRows(): array
    {
        $out = [];
        $seen = [];
        foreach (array_merge($this->labelCreatedNoScanRows(), $this->labelCreatedOrderRows(), $this->warehousePendingOrderRows()) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && isset($seen[$id])) {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            if ($id !== '') {
                $seen[$id] = true;
            }
            $out[] = $row;
        }

        return $out;
    }

    protected function forgetSofOrderRowCaches(): void
    {
        $this->cachedLabelCreatedRows = null;
        $this->cachedPendingRows = null;
        $this->cachedInvoicedRows = null;
        $this->cachedRecdTransitCandidates = null;
    }

    /**
     * A tracking number means the Status column is the carrier result, not the
     * marketplace order status (Closed, Completed, and similar).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function preferCarrierStatusOnTrackedRows(array $rows): array
    {
        foreach ($rows as &$row) {
            if (! $this->rowHasSofTrackingNumber($row)) {
                continue;
            }
            $label = $this->carrierShipmentStatusLabel((string) ($row['shipment_status'] ?? ''));
            $row['status_label'] = $label ?? '';
        }
        unset($row);

        return $rows;
    }

    protected function carrierShipmentStatusLabel(string $shipmentStatus): ?string
    {
        return match ($shipmentStatus) {
            ShipmentTrackingService::STATUS_DELIVERED => 'Delivered',
            ShipmentTrackingService::STATUS_LOST => 'Lost in transit',
            ShipmentTrackingService::STATUS_CANCELLED => 'Cancelled',
            ShipmentTrackingService::STATUS_IN_TRANSIT => 'In Transit',
            ShipmentTrackingService::STATUS_PRESHIPMENT => 'Preshipment',
            ShipmentTrackingService::STATUS_OUT_FOR_DELIV => 'Out for Delivery',
            ShipmentTrackingService::STATUS_PICKUP => 'Available for Pickup',
            ShipmentTrackingService::STATUS_INFO_RECEIVED => 'Label Created / No Scan',
            ShipmentTrackingService::STATUS_PENDING => 'Pending',
            ShipmentTrackingService::STATUS_NOT_FOUND => 'Not Found (carrier)',
            ShipmentTrackingService::STATUS_EXPIRED => 'Expired',
            ShipmentTrackingService::STATUS_EXCEPTION => 'Exception',
            ShipmentTrackingService::STATUS_FAILED => 'Delivery Failure',
            default => null,
        };
    }

    /**
     * Attach Shopify on-hand INV (shopify_skus.inv) by SKU — same source as marketplace INV columns.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachInvToOrderRows(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        $skus = [];
        foreach ($rows as $row) {
            foreach ($this->rowLookupSkus($row) as $sku) {
                $skus[$sku] = true;
            }
        }

        if ($skus === []) {
            return $rows;
        }

        $shopifyBySku = ShopifySku::mapByProductSkus(array_keys($skus));

        foreach ($rows as &$row) {
                $row['INV'] = 0;
            foreach ($this->rowLookupSkus($row) as $sku) {
                $shopify = $shopifyBySku->get($sku);
                if (! $shopify) {
                continue;
            }
                $row['INV'] = (int) ($shopify->inv ?? 0);
                if (empty($row['sku_image'])) {
                $row['sku_image'] = $this->resolveSkuImageUrl($shopify->image_src ?? null);
                }
                break;
            }
        }
        unset($row);

        return $rows;
    }

    protected function resolveSkuImageUrl(mixed $url): ?string
    {
        $url = trim((string) ($url ?? ''));
        if ($url === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return 'https:'.$url;
        }
        if (str_starts_with($url, '/')) {
            return url($url);
        }

        return asset($url);
    }

    /**
     * Attach Shipping Master label type + qty + dimensions (product_master.Values) by SKU.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachShippingMasterLabelToOrderRows(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('product_master')) {
            return $rows;
        }

        $skus = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $skus[$sku] = true;
            }
        }
        if ($skus === []) {
            return $rows;
        }

        $shippingByNorm = [];
        $allowed = ['ENV', 'STD', 'O-Size', 'Pallet', 'OV-Wt'];

        $scalar = static function (array $values, string $key) {
            if (! array_key_exists($key, $values) || $values[$key] === null || $values[$key] === '') {
                return null;
            }
            $v = $values[$key];
            if (is_numeric($v)) {
                return 0 + $v;
            }

            return trim((string) $v);
        };

        try {
            ProductMaster::query()
                ->whereIn('sku', array_keys($skus))
                ->get(['sku', 'Values', 'main_image', 'main_image_brand', 'image1'])
                ->each(function ($product) use (&$shippingByNorm, $allowed, $scalar) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($product->sku ?? ''));
                    if ($norm === '' || isset($shippingByNorm[$norm])) {
                        return;
                    }
                    $values = is_array($product->Values)
                        ? $product->Values
                        : (is_string($product->Values) ? (json_decode($product->Values, true) ?: []) : []);
                    $labelType = isset($values['label_type']) ? trim((string) $values['label_type']) : '';
                    if ($labelType === '') {
                        $labelType = 'STD';
                    }
                    if (! in_array($labelType, $allowed, true)) {
                        // keep custom value as-is (matches previous behavior)
                    }
                    $image = $this->resolveSkuImageUrl($product->main_image ?? null)
                        ?? $this->resolveSkuImageUrl($product->main_image_brand ?? null)
                        ?? $this->resolveSkuImageUrl($product->image1 ?? null);
                    $shippingByNorm[$norm] = [
                        'label' => $labelType,
                        'label_qty' => $scalar($values, 'label_qty'),
                        'wt_act' => $scalar($values, 'wt_act'),
                        'l' => $scalar($values, 'l'),
                        'w' => $scalar($values, 'w'),
                        'h' => $scalar($values, 'h'),
                        'wt_decl' => $scalar($values, 'wt_decl'),
                        'l_decl' => $scalar($values, 'l_decl'),
                        'w_decl' => $scalar($values, 'w_decl'),
                        'h_decl' => $scalar($values, 'h_decl'),
                        'sku_image' => $image,
                    ];
                });
        } catch (\Throwable) {
            // leave shipping fields null on failure
        }

        foreach ($rows as &$row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $empty = [
                'label' => null,
                'label_qty' => null,
                'wt_act' => null,
                'l' => null,
                'w' => null,
                'h' => null,
                'wt_decl' => null,
                'l_decl' => null,
                'w_decl' => null,
                'h_decl' => null,
                'sku_image' => null,
            ];
            if ($sku === '') {
                foreach ($empty as $k => $v) {
                    if ($k === 'sku_image' && ! empty($row['sku_image'])) {
                        continue;
                    }
                    $row[$k] = $v;
                }
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $ship = ($norm !== '' && isset($shippingByNorm[$norm])) ? $shippingByNorm[$norm] : $empty;
            foreach ($ship as $k => $v) {
                if ($k === 'sku_image') {
                    // Prefer Shopify image already attached; fall back to product_master.
                    if (empty($row['sku_image'])) {
                        $row['sku_image'] = $v;
                    }
                    continue;
                }
                $row[$k] = $v;
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * eBay stores creationDate as a UTC wall clock with the Z removed.
     * Prefer the payload instant so the page does not read that clock as Pacific.
     *
     * @param  array<string, mixed>  $normalized
     */
    protected function ebayDisplayedOrderDate(object $order, array $normalized): mixed
    {
        return $this->utcWallClockDisplayedDate(
            $order,
            'order_date',
            $normalized['raw_payload'] ?? null,
            ['creationDate']
        ) ?? ($normalized['order_date'] ?? null);
    }

    /**
     * Datetime columns that store a UTC wall clock (Z stripped). Read that instant,
     * do not treat the clock as Pacific.
     *
     * @param  list<string>  $payloadKeys
     */
    protected function utcWallClockDisplayedDate(object $order, string $column, mixed $payload, array $payloadKeys): mixed
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }
        if (is_array($payload)) {
            foreach ($payloadKeys as $key) {
                $created = trim((string) ($payload[$key] ?? ''));
                if ($created !== '') {
                    return $created;
                }
            }
        }

        $raw = method_exists($order, 'getRawOriginal') ? $order->getRawOriginal($column) : null;
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw) === 1) {
            return $raw;
        }

        return str_replace(' ', 'T', $raw).'Z';
    }

    protected function formatOrderDate(mixed $value, ?string $valueTz = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $displayTz = $this->sofTimezone();
        $storageTz = $valueTz ?: $this->sofStorageTimezone();

        try {
            if ($value instanceof \DateTimeInterface) {
                if ($valueTz !== null) {
                    $raw = Carbon::instance(\DateTimeImmutable::createFromInterface($value))
                        ->format('Y-m-d H:i:s');

                    return Carbon::parse($raw, $storageTz)->timezone($displayTz)->format('Y-m-d H:i:s');
                }

                return Carbon::parse($value)->timezone($displayTz)->format('Y-m-d H:i:s');
            }

            $raw = trim((string) $value);
            if ($raw === '') {
                return null;
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
                return Carbon::createFromFormat('Y-m-d', $raw, $displayTz)->startOfDay()->format('Y-m-d H:i:s');
            }

            $hasOffset = (bool) preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw);
            $dt = $hasOffset
                ? Carbon::parse($raw)
                : Carbon::parse($raw, $storageTz);

            return $dt->timezone($displayTz)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return trim((string) $value) !== '' ? trim((string) $value) : null;
        }
    }

    /**
     * Best-effort tracking number from stored marketplace order payload.
     */
    protected function extractTrackingNumber(string $slug, mixed $rawPayload): ?string
    {
        if (is_string($rawPayload)) {
            $decoded = json_decode($rawPayload, true);
            $rawPayload = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($rawPayload)) {
            return null;
        }

        $order = $rawPayload['order'] ?? $rawPayload;
        if (! is_array($order)) {
            return null;
        }

        $scalarKeys = [
            'shipping_code',
            'tracking_number',
            'trackingNumber',
            'TrackingNumber',
            'PackageTrackingDetails',
            'logistics_no',
            'tracking',
            'waybillNo',
            'waybill_no',
            'expressNo',
            'express_no',
            'billNo',
            'shipmentTrackingNumber',
            'ShipmentTrackingNumber',
            'TrackingID',
            'tracking_id',
            'shipmentTrackingNumber',
            'shipment_tracking_number',
        ];

        foreach ($scalarKeys as $key) {
            if (! empty($order[$key]) && is_scalar($order[$key])) {
                $val = trim((string) $order[$key]);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        foreach (['shipment', 'shipping', 'fulfillment', 'packageInfo', 'PackageTrackingDetails', 'FulfillmentData'] as $nestedKey) {
            $nested = $order[$nestedKey] ?? null;
            if (! is_array($nested)) {
                continue;
            }
            foreach (['tracking_number', 'trackingNumber', 'TrackingNumber', 'tracking', 'shipping_code', 'logistics_no', 'number'] as $key) {
                if (! empty($nested[$key]) && is_scalar($nested[$key])) {
                    $val = trim((string) $nested[$key]);
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
            $pkg = $nested['PackageTrackingDetails'] ?? $nested['packageTrackingDetails'] ?? null;
            if (is_array($pkg)) {
                foreach (['TrackingNumber', 'tracking_number', 'trackingNumber'] as $key) {
                    if (! empty($pkg[$key]) && is_scalar($pkg[$key])) {
                        $val = trim((string) $pkg[$key]);
                        if ($val !== '') {
                            return $val;
                        }
                    }
                }
            }
        }

        foreach (['fulfillments', 'fulfillmentList', 'Fulfillments', 'shippingFulfillments', 'shipping_fulfillments'] as $listKey) {
            $list = $order[$listKey] ?? null;
            if (! is_array($list)) {
                continue;
            }
            foreach ($list as $item) {
                if (! is_array($item)) {
                    continue;
                }
                foreach (['tracking_number', 'trackingNumber', 'TrackingNumber', 'tracking', 'shipmentTrackingNumber'] as $key) {
                    if (! empty($item[$key]) && is_scalar($item[$key])) {
                        $val = trim((string) $item[$key]);
                        if ($val !== '') {
                            return $val;
                        }
                    }
                }
            }
        }

        // Newegg package list / Faire shipments / AE logistics list
        foreach (['PackageInfoList', 'packageInfoList', 'shipments', 'packages', 'logistic_info_list'] as $pkgKey) {
            $packages = $order[$pkgKey] ?? null;
            if (! is_array($packages)) {
                continue;
            }
            $items = array_is_list($packages) ? $packages : [$packages];
            if (isset($packages['aeop_tp_logistics_info_dto']) && is_array($packages['aeop_tp_logistics_info_dto'])) {
                $nested = $packages['aeop_tp_logistics_info_dto'];
                $items = array_is_list($nested) ? $nested : [$nested];
            }
            foreach ($items as $pkg) {
                if (! is_array($pkg)) {
                    continue;
                }
                foreach ([
                    'TrackingNumber', 'tracking_number', 'tracking', 'tracking_code',
                    'trackingCode', 'logistics_no', 'shipping_code', 'shipmentTrackingNumber',
                ] as $key) {
                    if (! empty($pkg[$key]) && is_scalar($pkg[$key])) {
                        $val = trim((string) $pkg[$key]);
                        if ($val !== '') {
                            return $val;
                        }
                    }
                }
            }
        }

        // Reverb / carrier tracking URLs
        $href = $order['_links']['web_tracking']['href'] ?? null;
        if (is_string($href) && $href !== '') {
            foreach ([
                '/tracknumbers=([A-Za-z0-9]+)/i',
                '/qtc_tLabels1=([A-Za-z0-9]+)/i',
                '/tracknum=([A-Za-z0-9]+)/i',
                '/tracking_numbers?=([A-Za-z0-9]+)/i',
            ] as $pattern) {
                if (preg_match($pattern, $href, $m) === 1) {
                    return $m[1];
                }
            }
        }

        return $this->extractTrackingNumberDeep($order);
    }

    /**
     * Walk nested marketplace payloads (eBay shippingFulfillments, lineItems, etc.).
     */
    protected function extractTrackingNumberDeep(array $node, int $depth = 0): ?string
    {
        if ($depth > 6) {
            return null;
        }

        foreach ($node as $key => $val) {
            $k = strtolower((string) $key);
            if (is_scalar($val) && $val !== '' && (
                str_contains($k, 'trackingnumber')
                || $k === 'tracking'
                || (str_contains($k, 'tracking') && (str_contains($k, 'number') || str_contains($k, 'code') || str_contains($k, 'id')))
            )) {
                $s = trim((string) $val);
                if (strlen($s) >= 8) {
                    return $s;
                }
            }
            if (is_array($val)) {
                $found = $this->extractTrackingNumberDeep($val, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Best-effort carrier name from a stored marketplace order payload.
     */
    protected function extractCarrierFromPayload(mixed $rawPayload): ?string
    {
        if (is_string($rawPayload)) {
            $decoded = json_decode($rawPayload, true);
            $rawPayload = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($rawPayload)) {
            return null;
        }

        $order = is_array($rawPayload['order'] ?? null) ? $rawPayload['order'] : $rawPayload;
        if (! is_array($order)) {
            return null;
        }

        foreach ([
            'shipping_carrier', 'carrier', 'carrier_name', 'CarrierName',
            'ShipService', 'logistics_type', 'shipping_company', 'courier',
            'tracking_company',
        ] as $key) {
            if (! empty($order[$key]) && is_scalar($order[$key])) {
                $val = trim((string) $order[$key]);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        foreach (['shipments', 'PackageInfoList', 'packageInfoList', 'shipment', 'shipping', 'packageInfo'] as $listKey) {
            $list = $order[$listKey] ?? null;
            if (! is_array($list) || $list === []) {
                continue;
            }
            $first = array_is_list($list) ? ($list[0] ?? null) : $list;
            if (! is_array($first)) {
                continue;
            }
            foreach (['carrier', 'carrier_name', 'ShipCarrier', 'logistics_service_name', 'service', 'tracking_company'] as $key) {
                if (! empty($first[$key]) && is_scalar($first[$key])) {
                    $val = trim((string) $first[$key]);
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Fill empty Carrier cells from the tracking number (UPS 1Z…, USPS 94…, FedEx, etc.).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function fillCarrierFromTrackingNumbers(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['tracking_company'] = TrackingCarrierGuesser::fill(
                isset($row['tracking_company']) ? (string) $row['tracking_company'] : null,
                isset($row['tracking_number']) ? (string) $row['tracking_number'] : null
            );
        }
        unset($row);

        return $rows;
    }

    protected function orderStatusLabel(string $slug, string $status): string
    {
        $upper = strtoupper($status);
        $lower = strtolower($status);

        return match (true) {
            in_array($slug, ['ebay1', 'ebay2', 'ebay3'], true) && $upper === 'NOT_STARTED' => 'Pending',
            in_array($slug, ['ebay1', 'ebay2', 'ebay3'], true) && $upper === 'FULFILLED' => 'Label Created',
            $slug === 'amazon' && $upper === 'UNSHIPPED' => 'Pending',
            $slug === 'amazon' && in_array($upper, ['SHIPPED', 'PARTIALLYSHIPPED'], true) => 'Label Created',
            $slug === 'newegg' && ((string) $status === '0') => 'Pending',
            $slug === 'newegg' && ((string) $status === '3') => 'Invoiced',
            $slug === 'reverb' && $lower === 'paid' => 'Pending',
            $slug === 'reverb' && $lower === 'shipped' => 'Shipped',
            $slug === 'reverb' && $lower === 'received' => 'Received',
            $slug === 'shein' && (
                $lower === 'to be shipped'
                || $lower === 'to be shipped by shein'
                || $lower === 'pending'
            ) => 'Pending',
            $slug === 'shein' && $lower === 'received' => 'Received',
            in_array($slug, ['temu', 'temu2'], true) && $upper === 'UN_SHIPPING' => 'Pending',
            in_array($slug, ['temu', 'temu2'], true) && in_array($upper, ['SHIPPED', 'PARTIALLY_SHIPPED'], true) => 'Label Created',
            in_array($slug, ['temu', 'temu2'], true) && in_array($upper, ['DELIVERED', 'PARTIALLY_DELIVERED'], true) => 'Delivered',
            in_array($slug, ['aliexpress', 'alibaba'], true)
                && str_replace([' ', '-'], '_', $upper) === 'WAIT_SELLER_SEND_GOODS' => 'Pending',
            $slug === 'aliexpress' && $upper === 'WAIT_BUYER_ACCEPT_GOODS' => 'Shipped',
            $slug === 'alibaba' && $upper === 'WAIT_BUYER_ACCEPT_GOODS' => 'Shipped',
            $slug === 'faire' && $upper === 'DELIVERED' => 'Delivered',
            $slug === 'wayfair' && in_array($lower, ['open', 'accepted'], true) => 'Pending',
            in_array($slug, ['bestbuy', 'macy', 'purchasingpower'], true)
                && (
                    in_array(str_replace([' ', '-'], '_', $upper), ['SHIPPING', 'TO_COLLECT', 'AWAITING_SHIPMENT'], true)
                    || str_contains($lower, 'awaiting shipment')
                ) => 'Pending',
            $slug === 'doba' && str_replace([' ', '-'], '_', $upper) === 'UNSHIPPED' => 'Pending',
            $slug === 'doba' && in_array(str_replace([' ', '-'], '_', $upper), ['IN_TRANSIT', 'INTRANSIT'], true) => 'In Transit',
            default => $status !== '' ? str_replace('_', ' ', $status) : '—',
        };
    }

    /**
     * Save / clear a top badge link (GOFO, VEEQO, Shopify, Others).
     */
    public function saveBadgeLink(Request $request): JsonResponse
    {
        if (! Schema::hasTable('sales_order_fulfillment_badge_links')) {
            return response()->json([
                'success' => false,
                'message' => 'Run migrations: php artisan migrate',
            ], 422);
        }

        $validated = $request->validate([
            'badge_key' => 'required|string|in:'.implode(',', self::TOP_BADGE_KEYS),
            'link' => 'nullable|string|max:1000',
        ]);

        $link = trim((string) ($validated['link'] ?? ''));
        if ($link !== '') {
            if (! preg_match('#^(https?://|/|#)#i', $link)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid URL (https://… or a site path starting with /).',
                ], 422);
            }
        } else {
            $link = null;
        }

        $row = SalesOrderFulfillmentBadgeLink::query()->updateOrCreate(
            ['badge_key' => $validated['badge_key']],
            ['link' => $link]
        );

        return response()->json([
            'success' => true,
            'message' => $link ? 'Link saved.' : 'Link cleared.',
            'badge_key' => $row->badge_key,
            'link' => $row->link,
        ]);
    }

    /**
     * Progress for a Pull Tracking run that continues after the page is refreshed.
     */
    public function pullTrackingStatus(Request $request): JsonResponse
    {
        return response()->json(array_merge(
            ['success' => true],
            PullSofTrackingBackgroundJob::status($request->boolean('resume'))
        ));
    }

    public function pullTrackingNumbers(
        Request $request,
        TemuOrderTrackingPullService $temuPull,
        Temu2OrderTrackingPullService $temu2Pull,
        ChannelTrackingApiFallbackService $channelApiFallback,
        VeeqoShopifyFulfillmentService $labelTracking,
    ): JsonResponse {
        if (! app()->runningInConsole()) {
            @set_time_limit(45);
        }
        $deadline = microtime(true) + self::HTTP_PULL_DEADLINE_SECONDS;
        try {
            app(VeeqoApiService::class)->setTimeout(6);
            app(GofoExpressService::class)->setTimeout(6);
            app(FourSellerApiService::class)->setTimeout(5);
            // Prior SSL poison must not block GOFO/Veeqo for this request.
            \Illuminate\Support\Facades\Cache::forget('mm.label_ssl_broken');
        } catch (\Throwable $e) {
            // Timeouts are best-effort; continue with service defaults.
        }

        $limit = max(1, min(self::HTTP_PULL_MAX, (int) $request->input('limit', self::HTTP_PULL_MAX)));
        $channel = strtolower(trim((string) $request->input('channel', '')));
        // Resolve Channels quick-search label → slug when needed.
        if ($channel !== '') {
            foreach (MarketplaceManagerRegistry::channels() as $c) {
                $slug = strtolower((string) ($c['slug'] ?? ''));
                $label = strtolower((string) ($c['label'] ?? ''));
                if ($channel === $slug || $channel === $label) {
                    $channel = $slug;
                    break;
                }
            }
        }

        $selectedRaw = $request->input('selected', []);
        if (! is_array($selectedRaw)) {
            $selectedRaw = [];
        }
        $selectedOnly = filter_var($request->input('selected_only', false), FILTER_VALIDATE_BOOL);
        $selected = [];
        foreach ($selectedRaw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
            $item = [
                'mm_slug' => $slug,
                'row_id' => (int) ($row['row_id'] ?? 0),
                'show_id' => (int) ($row['show_id'] ?? $row['row_id'] ?? 0),
                'order_id' => trim((string) ($row['order_id'] ?? '')),
                'order_id_api' => trim((string) ($row['order_id_api'] ?? '')),
                'order_number' => trim((string) ($row['order_number'] ?? '')),
                'shopify_order_id' => trim((string) ($row['shopify_order_id'] ?? '')),
            ];
            if (
                $item['mm_slug'] === ''
                && $item['order_id'] === ''
                && $item['order_id_api'] === ''
                && $item['order_number'] === ''
                && $item['shopify_order_id'] === ''
            ) {
                continue;
            }
            $selected[] = $item;
        }
        $hasSelection = $selected !== [];
        if ($selectedOnly && ! $hasSelection) {
            return response()->json([
                'success' => false,
                'message' => 'No valid selected rows received. Check row checkboxes and try again.',
                'data' => [],
                'summary' => ['checked' => 0, 'with_tracking' => 0, 'updated' => 0, 'empty' => 0, 'selected' => 0],
            ], 422);
        }
        if (! $hasSelection) {
            return response()->json([
                'success' => false,
                'message' => 'Select orders (or wait for the table to finish loading), then click Pull Tracking. Unscoped pulls hit the gateway timeout.',
                'data' => [],
                'summary' => ['checked' => 0, 'with_tracking' => 0, 'updated' => 0, 'empty' => 0, 'selected' => 0],
            ], 422);
        }
        if (filter_var($request->input('background', false), FILTER_VALIDATE_BOOL)) {
            $replace = filter_var($request->input('replace', false), FILTER_VALIDATE_BOOL);
            $status = PullSofTrackingBackgroundJob::enqueue($selected, $replace);

            return response()->json([
                'success' => true,
                'background' => true,
                'message' => 'Pulling tracking in the background. Refreshing this page will not stop it.',
                'state' => $status['state'] ?? 'running',
                'total' => (int) ($status['total'] ?? count($selected)),
                'checked' => (int) ($status['checked'] ?? 0),
                'updated' => (int) ($status['updated'] ?? 0),
                'queued' => (int) ($status['queued'] ?? 0),
                'added' => (int) ($status['added'] ?? 0),
                'data' => [],
                'summary' => ['checked' => 0, 'with_tracking' => 0, 'updated' => 0, 'empty' => 0, 'selected' => count($selected)],
            ]);
        }
        $limit = max(1, min(self::HTTP_PULL_MAX, count($selected)));
        $selected = array_slice($selected, 0, $limit);

        $temuParents = [];
        $temu2Parents = [];
        foreach ($selected as $row) {
            $slug = $row['mm_slug'];
            // When Channels filter is Temu/Temu2, accept selected rows even if mm_slug was blank.
            if ($slug === '' && in_array($channel, ['temu', 'temu2'], true)) {
                $slug = $channel;
            }
            $parent = $row['order_id_api'] !== '' ? $row['order_id_api']
                : ($row['order_id'] !== '' ? $row['order_id'] : $row['order_number']);
            if ($slug === 'temu' && $parent !== '') {
                $temuParents[$parent] = true;
            }
            if ($slug === 'temu2' && $parent !== '') {
                $temu2Parents[$parent] = true;
            }
            // Channel filter Temu + selected rows: still pull even if slug was mis-tagged.
            if ($channel === 'temu' && $parent !== '' && ($slug === '' || $slug === 'temu')) {
                $temuParents[$parent] = true;
            }
            if ($channel === 'temu2' && $parent !== '' && ($slug === '' || $slug === 'temu2')) {
                $temu2Parents[$parent] = true;
            }
        }

        $pullTemu = $hasSelection
            ? ($temuParents !== [])
            : ($channel === '' || $channel === 'temu');
        $pullTemu2 = $hasSelection
            ? ($temu2Parents !== [])
            : ($channel === '' || $channel === 'temu2');

        try {
            $checked = 0;
            $updated = 0;
            $withTracking = 0;
            $rows = [];
            $parts = [];
            $hardFail = false;
            $timedOut = false;
            $retryAfterMs = 0;
            $processedKeys = [];
            $parts[] = 'Selected rows: '.count($selected).'.';

            $labelCandidates = [];
            foreach ($selected as $row) {
                $slug = strtolower((string) ($row['mm_slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $labelCandidates[] = [
                    'id' => (string) ($row['id'] ?? ''),
                    'mm_slug' => $slug,
                    'row_id' => (int) ($row['row_id'] ?? 0),
                    'show_id' => (int) ($row['show_id'] ?? $row['row_id'] ?? 0),
                    'order_id' => (string) ($row['order_id'] ?? ''),
                    'order_id_api' => (string) ($row['order_id_api'] ?? ''),
                    'order_number' => (string) ($row['order_number'] ?? ''),
                    'shopify_order_id' => (string) ($row['shopify_order_id'] ?? ''),
                    'tracking_number' => '',
                ];
            }

            if ($labelCandidates !== [] && microtime(true) < $deadline) {
                $labelPull = $this->pullLabelTrackingFromApis(
                    $labelCandidates,
                    $limit,
                    $labelTracking,
                    $deadline,
                    true
                );
                $checked += (int) ($labelPull['checked'] ?? 0);
                $updated += (int) ($labelPull['updated'] ?? 0);
                $withTracking += (int) ($labelPull['with_tracking'] ?? 0);
                if (($labelPull['message'] ?? '') !== '') {
                    $parts[] = (string) $labelPull['message'];
                }
                $rows = array_merge($rows, $labelPull['rows'] ?? []);
                $processedKeys = array_merge($processedKeys, $labelPull['processed_keys'] ?? []);
                if (! empty($labelPull['truncated'])) {
                    $timedOut = true;
                }
                $retryAfterMs = max($retryAfterMs, (int) ($labelPull['retry_after_ms'] ?? 0));
                $handled = array_fill_keys(array_map('strval', (array) ($labelPull['processed_keys'] ?? [])), true);
                foreach ($labelCandidates as $cand) {
                    $candSlug = strtolower((string) ($cand['mm_slug'] ?? ''));
                    if (! in_array($candSlug, ['temu', 'temu2'], true)) {
                        continue;
                    }
                    if (! isset($handled[$this->sofPullRowKey($cand)])) {
                        continue;
                    }
                    $parent = trim((string) (
                        ($cand['order_id_api'] ?? '') !== ''
                            ? $cand['order_id_api']
                            : (($cand['order_id'] ?? '') !== '' ? $cand['order_id'] : ($cand['order_number'] ?? ''))
                    ));
                    if ($parent === '') {
                        continue;
                    }
                    unset($temuParents[$parent], $temu2Parents[$parent]);
                }
            } elseif ($labelCandidates !== []) {
                $timedOut = true;
            }

            if ($pullTemu && microtime(true) < $deadline) {
                $temu = $temuPull->pullForParents(array_keys($temuParents), true);
                $checked += (int) ($temu['checked'] ?? 0);
                $updated += (int) ($temu['updated'] ?? 0);
                $withTracking += (int) ($temu['updated'] ?? 0);
                $parts[] = 'Temu API: '.((string) ($temu['message'] ?? 'done'));
                if (empty($temu['success']) && (int) ($temu['checked'] ?? 0) === 0) {
                    $hardFail = true;
                }
                $rows = array_merge($rows, $temu['rows'] ?? []);
            } elseif ($pullTemu) {
                $timedOut = true;
            }

            if ($pullTemu2 && microtime(true) < $deadline) {
                $temu2 = $temu2Pull->pullForParents(array_keys($temu2Parents), true);
                $checked += (int) ($temu2['checked'] ?? 0);
                $updated += (int) ($temu2['updated'] ?? 0);
                $withTracking += (int) ($temu2['updated'] ?? 0);
                $parts[] = 'Temu 2 API: '.((string) ($temu2['message'] ?? 'done'));
                if (empty($temu2['success']) && (int) ($temu2['checked'] ?? 0) === 0) {
                    $hardFail = true;
                }
                $rows = array_merge($rows, $temu2['rows'] ?? []);
            } elseif ($pullTemu2) {
                $timedOut = true;
            }

            if ($timedOut) {
                $parts[] = 'Stopped early to stay under the gateway timeout; remaining orders continue in the next batch.';
            }

            $empty = max(0, $checked - $withTracking);
            $message = implode(' ', $parts);
            if ($message === '') {
                $message = $hasSelection
                    ? 'Nothing to pull for the selected rows.'
                    : 'Nothing to pull for the selected channel.';
            } elseif ($checked === 0 && ! $hardFail) {
                $message .= $hasSelection
                    ? ' No matching marketplace orders were checked — verify selected rows / channel.'
                    : ' No orders missing tracking were found for this channel (select rows to re-pull existing).';
            }

            $rows = $this->fillCarrierFromTrackingNumbers($rows);

            return response()->json([
                'success' => ! $hardFail,
                'message' => $message,
                'truncated' => $timedOut,
                'retry_after_ms' => $retryAfterMs,
                'processed_keys' => array_values(array_unique($processedKeys)),
                'summary' => [
                    'checked' => $checked,
                    'with_tracking' => $withTracking,
                    'updated' => $updated,
                    'empty' => $empty,
                    'channel' => $channel !== '' ? $channel : 'all',
                    'selected' => $hasSelection ? count($selected) : 0,
                ],
                'data' => $rows,
            ], $hardFail ? 422 : 200);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to pull tracking numbers: '.$e->getMessage(),
                'data' => [],
                'summary' => ['checked' => 0, 'with_tracking' => 0, 'updated' => 0, 'empty' => 0, 'selected' => 0],
            ], 500);
        }
    }

    /**
     * Recent Temu/Temu2 rows with API-pulled tracking for the Pull Tracking modal.
     *
     * @return list<array<string, mixed>>
     */
    protected function recentTemuPulledTrackingRows(string $slug, int $limit = 40): array
    {
        $limit = max(1, min(100, $limit));
        $model = $slug === 'temu2' ? Temu2Order::class : TemuOrder::class;
        $table = $slug === 'temu2' ? 'temu2_orders' : 'temu_orders';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tracking_number')) {
            return [];
        }

        $label = $slug === 'temu2' ? 'Temu 2' : 'Temu';

        return $model::query()
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')
            ->whereNotNull('tracking_fetched_at')
            ->orderByDesc('tracking_fetched_at')
            ->limit($limit)
            ->get(['parent_order_sn', 'order_sn', 'tracking_number', 'carrier', 'tracking_fetched_at'])
            ->map(function ($row) use ($label) {
                return [
                    'order_number' => (string) ($row->parent_order_sn ?: $row->order_sn ?: ''),
                    'shopify_order_id' => null,
                    'tracking_number' => (string) ($row->tracking_number ?? ''),
                    'tracking_company' => TrackingCarrierGuesser::fill(
                        (string) ($row->carrier ?? ''),
                        (string) ($row->tracking_number ?? '')
                    ) ?? '',
                    'fulfillment_status' => $label.' API',
                    'shipment_status' => '',
                    'note' => 'Pulled from Temu OpenAPI (not Shopify)',
                ];
            })
            ->all();
    }

    /**
     * Every 15 minutes: Label Created / Pending rows still missing a tracking number.
     * Looks up Veeqo / GOFO / 4Seller and writes the number onto the channel order.
     *
     * @return array{checked: int, updated: int, with_tracking: int, message: string, candidates: int}
     */
    public function pullMissingLabelCreatedTracking(int $limit = 80, ?float $deadline = null): array
    {
        $limit = max(1, min(400, $limit));
        $this->ignoreShopifyFulfilledEmptyTrackingOnce();
        $ignored = $this->gofoEmptyOnceIgnoredIds();
        $candidates = $this->missingLabelTrackingRows();
        $filtered = [];
        foreach ($candidates as $row) {
            if (! is_array($row)) {
                continue;
            }
            $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
            if ($slug === '' || in_array($slug, ['temu', 'temu2'], true)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '' && isset($ignored[$id])) {
                continue;
            }
            $filtered[] = $row;
        }

        // Each run used to start at the same first 400, so the rest of the red
        // rows never got a lookup. Skip orders checked in the last 45 minutes.
        $recent = Cache::get('sof.pull.recently_checked', []);
        if (! is_array($recent)) {
            $recent = [];
        }
        $now = time();
        $fresh = [];
        $deferred = [];
        foreach ($filtered as $row) {
            $key = $this->sofPullRowKey($row);
            $seenAt = ($key !== '' && isset($recent[$key])) ? (int) $recent[$key] : 0;
            if ($seenAt > 0 && ($now - $seenAt) < 2700) {
                $deferred[] = $row;
            } else {
                $fresh[] = $row;
            }
        }
        $ordered = array_merge($fresh, $deferred);

        $result = $this->pullLabelTrackingFromApis(
            $ordered,
            $limit,
            app(VeeqoShopifyFulfillmentService::class),
            $deadline,
            true
        );
        foreach ((array) ($result['processed_keys'] ?? []) as $key) {
            $key = trim((string) $key);
            if ($key !== '') {
                $recent[$key] = $now;
            }
        }
        if (count($recent) > 4000) {
            asort($recent);
            $recent = array_slice($recent, -2500, null, true);
        }
        Cache::put('sof.pull.recently_checked', $recent, now()->addHours(6));
        $result['candidates'] = count($filtered);

        return $result;
    }

    /**
     * eBay / TikTok / Doba can already have the label on the channel API.
     * That lookup stays short so GOFO/4Seller/Veeqo still run in the same request.
     */
    protected function sofPrefersLiveChannelTracking(string $slug): bool
    {
        return in_array(strtolower(trim($slug)), [
            'ebay1',
            'ebay2',
            'ebay3',
            'tiktok',
            'tiktok2',
            'doba',
            'wayfair',
        ], true);
    }

    /**
     * Pull tracking from Veeqo / GOFO / 4Seller for SOF rows that still have no number.
     *
     * @param  list<array<string, mixed>>  $candidateRows
     * @return array{checked: int, updated: int, with_tracking: int, message: string, rows: list<array<string, mixed>>, truncated: bool, processed_keys: list<string>}
     */
    protected function pullLabelTrackingFromApis(
        array $candidateRows,
        int $limit,
        VeeqoShopifyFulfillmentService $labels,
        ?float $deadline = null,
        bool $fast = false,
    ): array {
        $limit = max(1, min(400, $limit));
        $checked = 0;
        $updated = 0;
        $withTracking = 0;
        $outRows = [];
        $seen = [];
        $truncated = false;
        $retryAfterMs = 0;
        $processedKeys = [];

        foreach ($candidateRows as $row) {
            if ($checked >= $limit) {
                break;
            }
            if ($deadline !== null && microtime(true) >= $deadline) {
                $truncated = true;
                break;
            }
            if (! is_array($row)) {
                continue;
            }
            $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            $showId = (int) ($row['show_id'] ?? $row['row_id'] ?? 0);
            $orderKey = strtolower(trim((string) (
                $row['order_id_api']
                ?? $row['order_id']
                ?? $row['order_number']
                ?? ''
            )));
            $dedupe = $slug.'|'.$showId.'|'.$orderKey;
            if (isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;

            if ($slug === 'amazon') {
                $amazonOrder = AmazonOrder::query()->find($showId);
                if ($amazonOrder === null) {
                    $amazonOid = trim((string) ($row['order_id'] ?? $row['order_id_api'] ?? ''));
                    if ($amazonOid !== '') {
                        $amazonOrder = AmazonOrder::query()->where('amazon_order_id', $amazonOid)->first();
                    }
                }
                if ($amazonOrder && $amazonOrder->isFba()) {
                    $processedKeys[] = $this->sofPullRowKey($row);
                    continue;
                }
                if ($amazonOrder) {
                    $showId = (int) $amazonOrder->id;
                }
            }

            $checked++;
            $processedKeys[] = $this->sofPullRowKey($row);

            $refs = [];
            foreach (['order_id', 'order_id_api', 'order_number', 'shopify_order_id'] as $k) {
                $v = trim((string) ($row[$k] ?? ''));
                if ($v !== '') {
                    $refs[] = $v;
                }
            }

            $local = null;
            if ($showId > 0) {
                $ctx = $labels->contextForMarketplaceOrder($slug, $showId);
                if (is_array($ctx)) {
                    foreach ((array) ($ctx['refs'] ?? []) as $ref) {
                        $refs[] = (string) $ref;
                    }
                    $sid = trim((string) ($ctx['shopify_order_id'] ?? ''));
                    if ($sid !== '') {
                        $refs[] = $sid;
                    }
                    $local = is_array($ctx['local_tracking'] ?? null) ? $ctx['local_tracking'] : null;
                }
            }

            $found = null;
            $secondsLeft = $deadline === null ? 30.0 : ($deadline - microtime(true));
            // Veeqo / GOFO / 4Seller first. Marketplace is only used when those have no number.
            if ($secondsLeft > 2.0) {
                $found = $labels->lookupLabelTracking($refs, $local, $fast);
                $secondsLeft = $deadline === null ? 30.0 : ($deadline - microtime(true));
            }
            if (
                ($found === null || trim((string) ($found['tracking'] ?? '')) === '')
                && $secondsLeft > 1.5
            ) {
                $found = $labels->lookupLiveChannelTracking($slug, $refs);
                if (is_array($found) && ! empty($found['retry'])) {
                    $truncated = true;
                    $retryAfterMs = 8000;
                    break;
                }
            }
            if ($found === null || trim((string) ($found['tracking'] ?? '')) === '') {
                continue;
            }

            $tn = trim((string) ($found['tracking'] ?? ''));
            if ($tn === '') {
                continue;
            }
            $carrier = TrackingCarrierGuesser::fill(
                (string) ($found['carrier'] ?? ''),
                $tn
            ) ?? '';
            $source = (string) ($found['source'] ?? 'label');

            $this->persistPulledChannelTracking($slug, $showId, $row, $tn, $carrier);
            $this->fulfillShopifyAfterPulledTracking($labels, $slug, $showId);
            $withTracking++;
            $updated++;
            $outRows[] = [
                'id' => (string) ($row['id'] ?? ''),
                'mm_slug' => $slug,
                'show_id' => $showId,
                'order_number' => (string) ($row['order_number'] ?? $row['order_id'] ?? ''),
                'shopify_order_id' => $row['shopify_order_id'] ?? null,
                'order_id' => (string) ($row['order_id'] ?? ''),
                'order_id_api' => (string) ($row['order_id_api'] ?? ''),
                'tracking_number' => $tn,
                'tracking_company' => $carrier,
                'fulfillment_status' => strtoupper($source),
                'shipment_status' => '',
                'note' => 'Pulled from '.match ($source) {
                    'veeqo' => 'Veeqo',
                    'gofo' => 'GOFO',
                    '4seller' => '4Seller',
                    'channel' => 'channel API',
                    default => 'marketplace order',
                },
            ];
        }

        $this->forgetSofOrderRowCaches();

        $message = $checked > 0
            ? 'Veeqo/GOFO, then marketplace: checked '.$checked.', found tracking on '.$withTracking.'.'
            : '';

        return [
            'checked' => $checked,
            'updated' => $updated,
            'with_tracking' => $withTracking,
            'message' => $message,
            'rows' => $outRows,
            'truncated' => $truncated,
            'retry_after_ms' => $retryAfterMs,
            'processed_keys' => array_values(array_unique(array_filter($processedKeys))),
        ];
    }

    /**
     * After SOF finds a GOFO/4Seller/Veeqo tracking number, copy it onto the
     * linked Shopify order (all marketplaces — not Amazon-only).
     */
    protected function fulfillShopifyAfterPulledTracking(
        VeeqoShopifyFulfillmentService $labels,
        string $slug,
        int $showId
    ): void {
        $slug = strtolower(trim($slug));
        if ($slug === '' || $showId <= 0) {
            return;
        }
        try {
            $labels->fulfillMarketplaceOrder($slug, $showId);
        } catch (\Throwable $e) {
            // SOF already has the number; Shopify retry happens on the next pull/job.
        }
    }

    /**
     * Stable key so the browser can retry only orders this request did not finish.
     *
     * @param  array<string, mixed>  $row
     */
    protected function sofPullRowKey(array $row): string
    {
        $id = trim((string) ($row['id'] ?? ''));
        if ($id !== '') {
            return $id;
        }
        $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
        $showId = (int) ($row['show_id'] ?? $row['row_id'] ?? 0);
        $order = trim((string) ($row['order_id_api'] ?? $row['order_id'] ?? $row['order_number'] ?? ''));

        return $slug.'|'.$showId.'|'.$order;
    }

    /**
     * Fill Label Created rows that still have no tracking (Veeqo / GOFO / Temu / channel API),
     * persist onto the marketplace order, then reload so Tracking + Carrier show immediately.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function hydrateMissingLabelTrackingOnRows(array $rows, int $limit = 40): array
    {
        $missing = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $missing[] = $row;
        }
        if ($missing === []) {
            return $rows;
        }

        $temuParents = [];
        $temu2Parents = [];
        $others = [];
        foreach ($missing as $row) {
            $slug = strtolower(trim((string) ($row['mm_slug'] ?? '')));
            $parent = trim((string) (
                $row['order_id_api']
                ?? $row['order_id']
                ?? $row['order_number']
                ?? ''
            ));
            if ($slug === 'temu' && $parent !== '') {
                $temuParents[$parent] = true;
            } elseif ($slug === 'temu2' && $parent !== '') {
                $temu2Parents[$parent] = true;
            } elseif ($slug !== '' && ! in_array($slug, ['temu', 'temu2'], true)) {
                $others[] = $row;
            }
        }

        if ($temuParents !== []) {
            try {
                app(TemuOrderTrackingPullService::class)->pullForParents(array_keys($temuParents), true);
            } catch (\Throwable) {
            }
        }
        if ($temu2Parents !== []) {
            try {
                app(Temu2OrderTrackingPullService::class)->pullForParents(array_keys($temu2Parents), true);
            } catch (\Throwable) {
            }
        }
        if ($others !== []) {
            try {
                app(ChannelTrackingApiFallbackService::class)->pullForMissingRows($others, $limit, null);
            } catch (\Throwable) {
            }
            $this->pullLabelTrackingFromApis(
                $others,
                $limit,
                app(VeeqoShopifyFulfillmentService::class)
            );
        }

        $this->forgetSofOrderRowCaches();

        return $this->labelCreatedNoScanRows();
    }

    /**
     * Newest Amazon Label Created rows still missing tracking — fill on this request
     * so the grid (Sep 22 at the top) is not waiting on the mm-tracking queue.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function fillRecentAmazonMissingTrackingOnRows(array $rows, int $limit = 3, float $seconds = 18.0): array
    {
        $missing = [];
        foreach ($rows as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            if (strtolower(trim((string) ($row['mm_slug'] ?? ''))) !== 'amazon') {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $id = (int) ($row['show_id'] ?? $row['row_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $missing[] = ['idx' => $idx, 'id' => $id, 'date' => (string) ($row['order_date'] ?? $row['updated_at'] ?? '')];
        }
        usort($missing, static fn (array $a, array $b) => strcmp((string) $b['date'], (string) $a['date']));
        $missing = array_slice($missing, 0, max(1, min(12, $limit)));
        if ($missing === []) {
            return $rows;
        }

        $deadline = microtime(true) + max(3.0, $seconds);
        $sync = app(AmazonTrackingSyncService::class);
        foreach ($missing as $item) {
            if (microtime(true) >= $deadline) {
                break;
            }
            try {
                $order = AmazonOrder::query()->with('items')->find((int) $item['id']);
                if ($order === null || $order->isFba() || $order->isCancelled()) {
                    continue;
                }
                $filled = $sync->fillTrackingForOrder($order, false);
                $tn = trim((string) ($filled['tracking'] ?? ''));
                if ($tn === '') {
                    continue;
                }
                $idx = (int) $item['idx'];
                $rows[$idx]['tracking_number'] = $tn;
                $rows[$idx]['tracking_company'] = TrackingCarrierGuesser::fill(
                    (string) ($filled['carrier'] ?? $rows[$idx]['tracking_company'] ?? ''),
                    $tn
                );
            } catch (\Throwable) {
            }
        }

        return $rows;
    }

    /**
     * Queue a background fill for Amazon Label Created rows that still have no tracking.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    protected function queueAmazonSofTrackingFillForRows(array $rows): void
    {
        $ids = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (strtolower(trim((string) ($row['mm_slug'] ?? ''))) !== 'amazon') {
                continue;
            }
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $id = (int) ($row['show_id'] ?? $row['row_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return;
        }
        $ids = array_slice($ids, 0, 40);
        sort($ids);
        $cacheKey = 'sof.amazon.fill.'.md5(implode(',', $ids));
        try {
            if (! Cache::add($cacheKey, 1, now()->addMinutes(3))) {
                return;
            }
            FillAmazonSofTrackingForIdsJob::dispatch($ids);
        } catch (\Throwable) {
            try {
                FillAmazonSofTrackingForIdsJob::dispatch($ids);
            } catch (\Throwable) {
            }
        }
    }

    /**
     * Save pulled tracking onto the channel order payload and the local Shopify order cache.
     *
     * @param  array<string, mixed>  $sofRow
     */
    protected function persistPulledChannelTracking(string $slug, int $showId, array $sofRow, string $tracking, string $carrier): void
    {
        $this->writeShopifyRawOrderTracking($sofRow, $tracking, $carrier);
        $this->enrollCarrierTrackingNumber($tracking, $carrier);

        try {
            $shopifyOrderId = trim((string) ($sofRow['shopify_order_id'] ?? ''));
            if ($showId > 0) {
                app(VeeqoShopifyFulfillmentService::class)->persistTrackingOntoMarketplaceOrder(
                    $slug,
                    $showId,
                    $shopifyOrderId,
                    $tracking,
                    $carrier
                );
            }

            if ($slug === 'amazon') {
                return;
            }

            if (in_array($slug, ['temu', 'temu2'], true)) {
                $model = $slug === 'temu2' ? Temu2Order::query()->find($showId) : TemuOrder::query()->find($showId);
                if ($model !== null) {
                    $model->tracking_number = $tracking;
                    if (Schema::hasColumn($model->getTable(), 'carrier')) {
                        $model->carrier = $carrier !== '' ? $carrier : $model->carrier;
                    }
                    $model->save();
                }

                return;
            }

            $class = match ($slug) {
                'ebay1' => Ebay1OrderMetric::class,
                'ebay2' => Ebay2OrderMetric::class,
                'ebay3' => Ebay3OrderMetric::class,
                'newegg' => NeweggOrderMetric::class,
                'shein' => SheinOrderMetric::class,
                'reverb' => ReverbOrderMetric::class,
                'faire' => FaireOrderMetric::class,
                'aliexpress' => AliexpressOrderMetric::class,
                'alibaba' => AlibabaOrderMetric::class,
                'topdawg' => TopDawgOrderMetric::class,
                'bestbuy' => BestBuyOrderMetric::class,
                'macy' => MacyOrderMetric::class,
                'wayfair' => WayfairDailyData::class,
                'purchasingpower' => PurchasingPowerSale::class,
                'doba' => DobaDailyData::class,
                default => null,
            };
            if ($class === null || $showId <= 0) {
                return;
            }
            $model = $class::query()->find($showId);
            if ($model === null) {
                return;
            }
            if (Schema::hasColumn($model->getTable(), 'tracking_number')) {
                $model->tracking_number = $tracking;
                if (Schema::hasColumn($model->getTable(), 'carrier')) {
                    $model->carrier = $carrier !== '' ? $carrier : ($model->carrier ?? null);
                } elseif (Schema::hasColumn($model->getTable(), 'carrier_name')) {
                    $model->carrier_name = $carrier !== '' ? $carrier : ($model->carrier_name ?? null);
                } elseif (Schema::hasColumn($model->getTable(), 'shipping_company')) {
                    $model->shipping_company = $carrier !== '' ? $carrier : ($model->shipping_company ?? null);
                }
            }
            foreach (['raw_payload', 'raw_json', 'raw_data', 'order_json'] as $field) {
                if (! Schema::hasColumn($model->getTable(), $field)) {
                    continue;
                }
                $raw = $model->{$field};
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    $raw = is_array($decoded) ? $decoded : [];
                }
                if (! is_array($raw)) {
                    $raw = [];
                }
                $raw['tracking_number'] = $tracking;
                $raw['carrier'] = $carrier;
                $model->{$field} = $raw;
                break;
            }
            $model->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Put a pulled tracking number onto the carrier-status queue (USPS / UPS / FedEx / GOFO).
     */
    protected function enrollCarrierTrackingNumber(string $tracking, string $carrier): void
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return;
        }
        $tn = trim($tracking);
        if ($tn === '' || strlen($tn) < 8) {
            return;
        }

        try {
            $now = now();
            $guessed = TrackingCarrierGuesser::fill($carrier !== '' ? $carrier : null, $tn) ?? $carrier;
            DB::table('carrier_tracking_statuses')->upsert(
                [[
                    'tracking_number' => mb_substr($tn, 0, 128),
                    'carrier' => $guessed !== '' ? mb_substr((string) $guessed, 0, 128) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['tracking_number'],
                ['carrier', 'updated_at']
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, mixed>  $sofRow
     */
    protected function writeShopifyRawOrderTracking(array $sofRow, string $tracking, string $carrier): void
    {
        if (! Schema::hasTable('shopify_raw_orders')) {
            return;
        }

        try {
            $now = now();
            $payload = [
                'tracking_number' => $tracking,
                'tracking_company' => $carrier !== '' ? $carrier : null,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('shopify_raw_orders', 'shipment_checked_at')) {
                $payload['shipment_checked_at'] = $now;
            }

            $sid = trim((string) ($sofRow['shopify_order_id'] ?? ''));
            $numericId = $this->shopifyNumericOrderId($sid);
            if ($numericId !== null) {
                $affected = DB::table('shopify_raw_orders')->where('order_id', $numericId)->update($payload);
                if ($affected > 0) {
                    return;
                }
            }

            $candidates = [];
            foreach (['order_number', 'order_id', 'order_id_api'] as $k) {
                $v = trim((string) ($sofRow[$k] ?? ''));
                if ($v === '') {
                    continue;
                }
                foreach ($this->shopifyTrackingLookupKeys($v) as $key) {
                    $candidates[] = $key;
                }
            }
            $candidates = array_values(array_unique($candidates));
            if ($candidates === []) {
                return;
            }
            DB::table('shopify_raw_orders')->whereIn('order_number', $candidates)->update($payload);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Queue a catch-up carrier status sync (returns immediately — does not block the browser).
     * Processes thousands of channel tracking numbers through the carrier APIs in the background.
     */
    public function refreshShipmentStatus(Request $request, ShipmentTrackingService $tracking): JsonResponse
    {
        if (! $tracking->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'No tracking provider configured. Add USPS / UPS / FedEx credentials in .env.',
            ], 422);
        }

        // Catch-up defaults: large batch, no stale skip — runs in queue so the UI stays fast.
        $limit = max(1, min(5000, (int) $request->input('limit', 2000)));
        $stale = max(0, (int) $request->input('stale', 0));
        $carrier = strtoupper(trim((string) $request->input('carrier', '')));
        $repairQuota = filter_var($request->input('repair_quota', true), FILTER_VALIDATE_BOOL);
        $catchUp = filter_var($request->input('catch_up', true), FILTER_VALIDATE_BOOL);

        try {
            SyncShipmentTrackingStatusJob::dispatch(
                $limit,
                $stale,
                $repairQuota,
                $catchUp,
                $carrier
            );

            return response()->json([
                'success' => true,
                'queued' => true,
                'queue' => 'shipment-tracking',
                'message' => "Shipment status sync queued for up to {$limit} tracking numbers."
                    .' Running in the background on the shipment-tracking queue.'
                    .' Refresh Label Created / In Transit in a few minutes.',
                'providers' => [
                    'usps' => $tracking->hasUsps(),
                    'ups' => $tracking->hasUps(),
                    'fedex' => $tracking->hasFedex(),
                    'gofo' => $tracking->hasGofo(),
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to queue shipment status sync: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fetch one tracking number from its carrier and store the status.
     */
    public function refreshShipmentStatusRow(Request $request, ShipmentTrackingService $tracking): JsonResponse
    {
        $number = trim((string) $request->input('tracking_number', ''));
        $carrier = trim((string) $request->input('carrier', ''));
        $normalized = strtoupper((string) preg_replace('/\s+/', '', $number));
        if ($normalized === '' || ! $this->looksLikeCarrierTrackingNumber($normalized)) {
            return response()->json([
                'success' => false,
                'message' => 'This row has no carrier tracking number to refresh.',
            ], 422);
        }
        if (! $tracking->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'No tracking provider configured. Add USPS / UPS / FedEx credentials in .env.',
            ], 422);
        }
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return response()->json([
                'success' => false,
                'message' => 'Carrier status storage is not available.',
            ], 422);
        }

        try {
            $results = $tracking->track([
                ['number' => $number, 'carrier' => $carrier !== '' ? $carrier : null],
            ], ['prefer_native' => true]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Carrier lookup failed: '.$e->getMessage(),
            ], 500);
        }

        $res = $results[$number] ?? $results[$normalized] ?? null;
        if ($res === null) {
            foreach ($results as $key => $value) {
                $keyNorm = strtoupper((string) preg_replace('/\s+/', '', (string) $key));
                if ($keyNorm === $normalized) {
                    $res = $value;
                    break;
                }
            }
        }

        if (! ShipmentTrackingService::isPersistableResult(is_array($res) ? $res : null)) {
            $detail = trim((string) (is_array($res) ? ($res['detail'] ?? $res['message'] ?? '') : ''));

            return response()->json([
                'success' => false,
                'message' => $detail !== '' ? $detail : 'The carrier did not return a status for this tracking number.',
            ], 422);
        }

        $status = (string) $res['status'];
        $detail = trim((string) ($res['detail'] ?? ''));
        $now = now();
        $storedNumber = $number;
        $existing = DB::table('carrier_tracking_statuses')
            ->where('tracking_number', $number)
            ->orWhere('tracking_number', $normalized)
            ->first();
        if ($existing && trim((string) ($existing->tracking_number ?? '')) !== '') {
            $storedNumber = (string) $existing->tracking_number;
        }

        DB::table('carrier_tracking_statuses')->updateOrInsert(
            ['tracking_number' => $storedNumber],
            [
                'carrier' => $carrier !== '' ? mb_substr($carrier, 0, 128) : ($existing->carrier ?? null),
                'shipment_status' => $status,
                'shipment_status_detail' => $detail !== '' ? mb_substr($detail, 0, 512) : null,
                'shipment_checked_at' => $now,
                'updated_at' => $now,
                'created_at' => $existing->created_at ?? $now,
            ]
        );

        $label = $this->carrierShipmentStatusLabel($status) ?? $status;

        return response()->json([
            'success' => true,
            'message' => 'Updated from the carrier: '.$label.'.',
            'shipment_status' => $status,
            'shipment_status_detail' => $detail !== '' ? $detail : null,
            'status_label' => $label,
            'tracking_company' => $carrier !== '' ? $carrier : null,
        ]);
    }

    /**
     * DISABLED: SOF must not call Shopify Admin API for tracking.
     * Use channel API pull (Temu / ChannelTrackingApiFallbackService) instead.
     *
     * @param  list<string|int>|null  $shopifyOrderIds
     * @return array{checked:int,updated:int,with_tracking:int,rows:list<array<string,mixed>>}
     */
    protected function backfillShopifyTrackingForLabelCreated(int $limit, bool $includeSamples = false, ?array $shopifyOrderIds = null): array
    {
        return ['checked' => 0, 'updated' => 0, 'with_tracking' => 0, 'rows' => []];
    }

    /**
     * Shopify order ids to pull for Label Created (eBay/Temu + Amazon Amz*), prefer missing tracking.
     *
     * @return list<int>
     */
    protected function labelCreatedShopifyOrderIdsForPull(int $limit): array
    {
        $ids = $this->labelCreatedShopifyOrderIds($limit);

        // Add Amazon-linked Shopify orders missing tracking.
        if (Schema::hasTable('shopify_raw_orders') && Schema::hasTable('amazon_orders')) {
            try {
                $amazonNumbers = $this->labelCreatedAmazonShopifyOrderNumbers(max($limit * 3, 60));
                if ($amazonNumbers !== []) {
                    $amzIds = DB::table('shopify_raw_orders')
                        ->whereIn('order_number', $amazonNumbers)
                        ->where(function ($q) {
                            $q->whereNull('tracking_number')->orWhere('tracking_number', '');
                        })
                        ->orderByDesc('order_id')
                        ->limit($limit)
                        ->pluck('order_id')
                        ->map(fn ($v) => (int) $v)
                        ->filter(fn ($v) => $v > 0)
                        ->all();
                    foreach ($amzIds as $id) {
                        $ids[] = $id;
                    }
                }
            } catch (\Throwable) {
                // ignore
            }
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        return array_slice($ids, 0, $limit);
    }

    /**
     * DISABLED: SOF Update Shipment Status must not sync via Shopify order ids / shopify_raw_orders writes.
     * Carrier status cron (tracking:sync-status) remains separate; tracking numbers come from channel APIs.
     *
     * @return array{checked:int,updated:int}
     */
    protected function syncLabelCreatedShipmentStatuses(ShipmentTrackingService $tracking, int $limit): array
    {
        return ['checked' => 0, 'updated' => 0];
    }

    /**
     * @return list<int>
     */
    protected function labelCreatedShopifyOrderIds(int $limit): array
    {
        $ids = [];
        $sources = [
            [Ebay1OrderMetric::class, "UPPER(TRIM(COALESCE(status, ''))) = ?", ['FULFILLED']],
            [Ebay2OrderMetric::class, "UPPER(TRIM(COALESCE(status, ''))) = ?", ['FULFILLED']],
            [Ebay3OrderMetric::class, "UPPER(TRIM(COALESCE(status, ''))) = ?", ['FULFILLED']],
        ];

        if (class_exists(TemuOrder::class) && Schema::hasTable((new TemuOrder)->getTable()) && Schema::hasColumn((new TemuOrder)->getTable(), 'shopify_order_id')) {
            $sources[] = [
                TemuOrder::class,
                "UPPER(TRIM(COALESCE(parent_order_status_text, order_status_text, ''))) IN (?, ?)",
                ['SHIPPED', 'PARTIALLY_SHIPPED'],
            ];
        }

        foreach ($sources as [$model, $sql, $bindings]) {
            if (! class_exists($model) || ! Schema::hasTable((new $model)->getTable())) {
                continue;
            }
            try {
                $chunk = $model::query()
                    ->whereRaw($sql, $bindings)
                    ->whereNotNull('shopify_order_id')
                    ->where('shopify_order_id', '!=', '')
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->pluck('shopify_order_id')
                    ->map(fn ($v) => (int) $v)
                    ->filter(fn ($v) => $v > 0)
                    ->all();
                foreach ($chunk as $id) {
                    $ids[$id] = true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        $idList = array_map('intval', array_keys($ids));
        if ($idList === []) {
            return [];
        }

        // Prefer orders still missing tracking (backfill targets).
        try {
            $missing = DB::table('shopify_raw_orders')
                ->whereIn('order_id', $idList)
                ->where(function ($q) {
                    $q->whereNull('tracking_number')->orWhere('tracking_number', '');
                })
                ->orderByDesc('order_id')
                ->limit($limit)
                ->pluck('order_id')
                ->map(fn ($v) => (int) $v)
                ->all();
            if ($missing !== []) {
                return $missing;
            }
        } catch (\Throwable) {
            // fall through
        }

        return array_slice($idList, 0, $limit);
    }

    /**
     * @return list<string>
     */
    protected function labelCreatedAmazonShopifyOrderNumbers(int $limit): array
    {
        if (! Schema::hasTable('amazon_orders')) {
            return [];
        }

        try {
            $since = now()->subDays(30)->toDateTimeString();
            $amazonIds = DB::table('amazon_orders')
                ->whereRaw("UPPER(TRIM(COALESCE(status, ''))) IN (?, ?)", ['SHIPPED', 'PARTIALLYSHIPPED'])
                ->where('order_date', '>=', $since)
                ->orderByDesc('id')
                ->limit(max($limit * 10, 200))
                ->pluck('amazon_order_id')
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }

        $numbers = [];
        foreach ($amazonIds as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $numbers[] = $id;
            $numbers[] = 'Amz'.$id;
        }

        return array_values(array_unique($numbers));
    }

    /**
     * @return list<array{key: string, label: string, link: ?string}>
     */
    protected function topBadgePayload(): array
    {
        $labels = [
            'gofo' => 'GOFO',
            'veeqo' => 'VEEQO',
            'shopify' => 'Shopify',
            'others' => 'Others',
        ];

        $links = [];
        if (Schema::hasTable('sales_order_fulfillment_badge_links')) {
            $links = SalesOrderFulfillmentBadgeLink::query()
                ->whereIn('badge_key', self::TOP_BADGE_KEYS)
                ->pluck('link', 'badge_key')
                ->all();
        }

        $out = [];
        foreach (self::TOP_BADGE_KEYS as $key) {
            $link = isset($links[$key]) ? trim((string) $links[$key]) : '';
            $out[] = [
                'key' => $key,
                'label' => $labels[$key],
                'link' => $link !== '' ? $link : null,
            ];
        }

        return $out;
    }

    /**
     * Save / clear the Ch Orders link for a channel_master row.
     */
    public function saveChOrdersLink(Request $request): JsonResponse
    {
        if (! Schema::hasTable('channel_master') || ! Schema::hasColumn('channel_master', 'ch_orders_link')) {
            return response()->json([
                'success' => false,
                'message' => 'Run migrations: php artisan migrate',
            ], 422);
        }

        $validated = $request->validate([
            'channel_id' => 'required|integer|exists:channel_master,id',
            'ch_orders_link' => 'nullable|string|max:1000',
        ]);

        $link = trim((string) ($validated['ch_orders_link'] ?? ''));
        if ($link !== '') {
            if (! preg_match('#^(https?://|/|#)#i', $link)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid URL (https://… or a site path starting with /).',
                ], 422);
            }
        } else {
            $link = null;
        }

        $channel = ChannelMaster::query()->findOrFail((int) $validated['channel_id']);
        $channel->ch_orders_link = $link;
        $channel->save();

        return response()->json([
            'success' => true,
            'message' => $link ? 'Ch Orders link saved.' : 'Ch Orders link cleared.',
            'ch_orders_link' => $link,
        ]);
    }

    /**
     * Pending (unfulfilled) order counts — same semantics as marketplace orders badges
     * (e.g. ebay3 NOT_STARTED → "Pending").
     *
     * @return array<string, int>
     */
    protected function pendingOrderCountsBySlug(): array
    {
        $counts = [];
        foreach (MarketplaceManagerRegistry::slugs() as $slug) {
            $counts[$slug] = 0;
        }
        foreach ($this->warehousePendingOrderRows() as $row) {
            $slug = (string) ($row['mm_slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $counts[$slug] = ($counts[$slug] ?? 0) + 1;
        }

        return $counts;
    }

    protected function pendingOrderCountForSlug(string $slug): int
    {
        $query = $this->scopedToLast30Days($this->pendingOrdersQuery($slug), $slug);
        if ($query === null) {
            return 0;
        }

        try {
            return (int) $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Count of Label Created / No Scan orders in the selected date range (all MM channels).
     * JSON key remains fulfilled_24h for frontend compatibility.
     */
    protected function fulfilledLast24HoursCount(): int
    {
        return count($this->labelCreatedNoScanRows());
    }

    /**
     * Fast badge totals for the SOF page. Avoids hydrating every tab's order rows
     * (that made /data take so long that Label Created looked empty).
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|null  $channelRows
     * @return array<string, int|string|null>
     */
    protected function collectPageSummaryTotals(?int $channelCount = null, $channelRows = null): array
    {
        if ($channelCount === null) {
            $channelCount = Schema::hasTable('channel_master')
                ? (int) ChannelMaster::query()
                    ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                    ->whereNotNull('channel')
                    ->where('channel', '!=', '')
                    ->count()
                : 0;
        }

        $pendingTotal = 0;
        if ($channelRows !== null) {
            $pendingTotal = (int) collect($channelRows)->sum(function ($row) {
                return ($row['pending_count'] ?? null) !== null ? (int) $row['pending_count'] : 0;
            });
        } else {
            $pendingTotal = (int) array_sum($this->pendingOrderCountsBySlug());
        }

        $scanDone = $this->scanDoneLast24HoursCount();
        $inReceived = $this->inReceivedOrdersCount();
        $invoicedTransit = count($this->invoicedTrackedForInTransit());

        return [
            'channel_count' => (int) $channelCount,
            'pending_total' => $pendingTotal,
            'fulfilled_24h' => count($this->labelCreatedNoScanRows()),
            'label_created_no_tracking' => 0,
            'scan_done_24h' => $scanDone,
            'in_transit_total' => $this->countAllOrders(
                fn (string $slug) => $this->scopedToLast30Days($this->inTransitOrdersQuery($slug), $slug)
            ) + $scanDone + $inReceived + $invoicedTransit,
            'in_received_total' => $inReceived,
            'received_by_carrier_total' => $scanDone + $inReceived,
            'invoiced_total' => count($this->excludeDisplayedInTransitRows(
                $this->excludeDisplayedDeliveredRows($this->invoicedOrderRows())
            )),
            'delivered_total' => $this->deliveredOrdersCount(),
            'not_authorized_total' => $this->notAuthorizedTrackingCount(),
            'all_order_total' => $this->allOrdersCount(),
            'calculated_at' => now($this->sofTimezone())->toDateTimeString(),
        ];
    }

    /**
     * Shipped/Received marketplace statuses (Received is counted separately).
     * JSON key remains scan_done_24h for snapshot compatibility.
     */
    protected function scanDoneLast24HoursCount(): int
    {
        return $this->countAllOrders(
            fn (string $slug) => $this->scopedToLast30Days($this->scanDoneOrdersQuery($slug), $slug)
        );
    }

    /**
     * Combined Shipped/Received + In Received (one "Received by carrier" tab).
     *
     * @return list<array<string, mixed>>
     */
    protected function receivedByCarrierOrderRows(): array
    {
        $shipped = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->scanDoneOrdersQuery($slug), $slug),
            true
        );
        $received = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->inReceivedOrdersQuery($slug), $slug),
            true
        );

        return $this->mergeOrderRowsById($shipped, $received);
    }

    protected function receivedByCarrierCount(): int
    {
        return $this->scanDoneLast24HoursCount() + $this->inReceivedOrdersCount();
    }

    /**
     * Count of In Transit orders in the last 30 days.
     * Same membership as inTransitData() — marketplace + carrier progress from Label Created.
     */
    protected function inTransitOrdersCount(): int
    {
        return count($this->recdTransitOrderRows());
    }

    /**
     * Recd Carrier rows plus In Transit rows, one list.
     *
     * @return list<array<string, mixed>>
     */
    protected function recdTransitOrderRows(): array
    {
        return $this->annotateInTransitScanPendingAlerts(
            $this->rowsWithSofTracking($this->recdTransitCandidateRows())
        );
    }

    /**
     * Recd/Transit membership before the tracking-number split.
     * Rows with no tracking number are shown on Label Created / No Tracking.
     *
     * @return list<array<string, mixed>>
     */
    protected function recdTransitCandidateRows(): array
    {
        if ($this->cachedRecdTransitCandidates !== null) {
            return $this->cachedRecdTransitCandidates;
        }

        return $this->cachedRecdTransitCandidates = $this->excludeDisplayedDeliveredRows(
            $this->excludeCarrierDeliveredRows(
                $this->mergeOrderRowsById(
                    $this->inTransitOrderRows(),
                    $this->receivedByCarrierOrderRows()
                )
            )
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function rowsWithSofTracking(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => $this->rowHasSofTrackingNumber($r)
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function rowsMissingSofTracking(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $r) => ! $this->rowHasSofTrackingNumber($r)
        ));
    }

    /**
     * Same rows the Delivered tab shows: marketplace delivered, carrier delivered,
     * and invoiced orders whose status is Delivered.
     *
     * @return list<array<string, mixed>>
     */
    protected function deliveredOrderRows(): array
    {
        $rows = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->deliveredOrdersQuery($slug), $slug),
            true
        );
        $fromCarrier = array_values(array_filter(
            $this->labelCreatedOrderRows(),
            fn (array $r) => $this->rowLooksDelivered($r)
        ));
        $rows = $this->mergeOrderRowsById($rows, $fromCarrier);
        $rows = $this->mergeOrderRowsById(
            $rows,
            $this->onlyCarrierDeliveredRows($this->inTransitOrderRows())
        );
        $rows = $this->mergeOrderRowsById($rows, $this->invoicedTrackedForDelivered());

        return $this->mergeOrderRowsById(
            $rows,
            array_values(array_filter(
                $this->invoicedOrderRows(),
                fn (array $r) => $this->rowDisplayedAsDelivered($r)
            ))
        );
    }

    protected function deliveredOrdersCount(): int
    {
        return count($this->deliveredOrderRows());
    }

    /**
     * Count of In Received orders in the last 30 days.
     */
    protected function inReceivedOrdersCount(): int
    {
        return $this->countAllOrders(
            fn (string $slug) => $this->scopedToLast30Days($this->inReceivedOrdersQuery($slug), $slug)
        );
    }

    /**
     * Count of Invoiced orders in the last 30 days.
     */
    protected function invoicedOrdersCount(): int
    {
        return $this->countAllOrders(
            fn (string $slug) => $this->scopedToLast30Days($this->invoicedOrdersQuery($slug), $slug)
        );
    }

    /**
     * Invoiced rows for the selected date range, with carrier shipment status attached.
     *
     * @return list<array<string, mixed>>
     */
    protected function invoicedOrderRows(): array
    {
        if ($this->cachedInvoicedRows !== null) {
            return $this->cachedInvoicedRows;
        }

        return $this->cachedInvoicedRows = $this->collectOrderRows(
            fn (string $slug) => $this->scopedToLast30Days($this->invoicedOrdersQuery($slug), $slug),
            true
        );
    }

    /**
     * Invoiced orders that already have a carrier tracking number.
     *
     * @return list<array<string, mixed>>
     */
    protected function invoicedRowsWithTracking(): array
    {
        return array_values(array_filter(
            $this->invoicedOrderRows(),
            fn (array $r) => $this->rowHasSofTrackingNumber($r)
        ));
    }

    /**
     * Tracking is present and the carrier is still awaiting the shipment.
     *
     * @return list<array<string, mixed>>
     */
    protected function invoicedTrackedForNoScan(): array
    {
        return array_values(array_filter(
            $this->invoicedRowsWithTracking(),
            fn (array $r) => $this->carrierIsAwaitingShipment($r)
        ));
    }

    protected function notAuthorizedTrackingCount(): int
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return 0;
        }

        try {
            return (int) $this->notAuthorizedTrackingQuery()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Marketplace order that owns a tracking number.
     *
     * @param  list<string>  $trackingNumbers
     * @return array<string, array<string, mixed>>
     */
    protected function channelOrdersByTrackingNumber(array $trackingNumbers): array
    {
        $wanted = [];
        foreach ($trackingNumbers as $tn) {
            $key = $this->trackingLookupKey($tn);
            $raw = trim($tn);
            if ($key !== '' && $raw !== '') {
                $wanted[$key] = $raw;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $labels = [];
        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            $slug = (string) ($channel['slug'] ?? '');
            if ($slug !== '') {
                $labels[$slug] = (string) ($channel['label'] ?? $slug);
            }
        }
        $meta = $this->channelMasterMetaBySlug();
        $found = [];

        foreach ($this->trackingToChannelOrderSources() as $source) {
            $missing = array_values(array_diff(array_keys($wanted), array_keys($found)));
            if ($missing === []) {
                break;
            }
            $table = $source['table'];
            $orderCol = $source['order_col'];
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tracking_number') || ! Schema::hasColumn($table, $orderCol)) {
                continue;
            }
            $select = ['tracking_number', $orderCol];
            if ($orderCol !== 'order_id' && empty($source['skip_id_fallback']) && Schema::hasColumn($table, 'order_id')) {
                $select[] = 'order_id';
            }
            if (Schema::hasColumn($table, 'platform_order_no')) {
                $select[] = 'platform_order_no';
            }
            if ($table === 'mirakl_daily_data' && Schema::hasColumn($table, 'channel_name')) {
                $select[] = 'channel_name';
            }
            $sofRow = (bool) ($source['sof'] ?? false) && Schema::hasColumn($table, 'id');
            if ($sofRow) {
                $select[] = 'id';
            }
            foreach (['sku', 'quantity', 'amount', 'order_date', 'order_created_at', 'display_title', 'product_name', 'goods_name'] as $extra) {
                if (! in_array($extra, $select, true) && Schema::hasColumn($table, $extra)) {
                    $select[] = $extra;
                }
            }

            foreach (array_chunk($missing, 400) as $chunk) {
                $needles = [];
                foreach ($chunk as $key) {
                    $needles[] = $wanted[$key];
                    if ($wanted[$key] !== $key) {
                        $needles[] = $key;
                    }
                }
                try {
                    $hits = DB::table($table)->whereIn('tracking_number', array_values(array_unique($needles)))->get($select);
                } catch (\Throwable) {
                    continue;
                }
                foreach ($hits as $hit) {
                    $key = $this->trackingLookupKey((string) ($hit->tracking_number ?? ''));
                    if ($key === '' || isset($found[$key]) || ! isset($wanted[$key])) {
                        continue;
                    }
                    $orderId = $this->displayOrderIdFromTrackingHit($hit, $orderCol);
                    if ($orderId === '' || $this->trackingLookupKey($orderId) === $key) {
                        continue;
                    }
                    $slug = (string) $source['slug'];
                    if ($table === 'mirakl_daily_data') {
                        $name = strtolower(trim((string) ($hit->channel_name ?? '')));
                        $slug = str_contains($name, 'macy') ? 'macy' : 'bestbuy';
                    }
                    $orderDate = null;
                    if (isset($hit->order_date) && $hit->order_date !== '') {
                        $orderDate = $hit->order_date;
                    } elseif (isset($hit->order_created_at) && $hit->order_created_at !== '') {
                        $orderDate = $hit->order_created_at;
                    }
                    $found[$key] = [
                        'slug' => $slug,
                        'label' => $labels[$slug] ?? ucwords(str_replace(['_', '-'], ' ', $slug)),
                        'order_id' => $orderId,
                        'row_id' => $sofRow ? (int) ($hit->id ?? 0) : 0,
                        'channel_id' => $meta[$slug]['channel_id'] ?? null,
                        'ch_orders_link' => $meta[$slug]['ch_orders_link'] ?? null,
                        'sku' => trim((string) ($hit->sku ?? '')),
                        'quantity' => $hit->quantity ?? '',
                        'amount' => $hit->amount ?? null,
                        'order_date' => $orderDate !== null && $orderDate !== '' ? $this->formatOrderDate($orderDate) : '',
                        'display_title' => trim((string) ($hit->display_title ?? $hit->product_name ?? $hit->goods_name ?? '')),
                    ];
                }
            }
        }

        $this->attachChannelOrdersFromJsonPayloads($wanted, $found, $labels, $meta);
        $this->attachSofShowIds($found);

        foreach ($found as &$hit) {
            $slug = (string) ($hit['slug'] ?? '');
            $rowId = (int) ($hit['row_id'] ?? 0);
            $ordersUrl = null;
            $orderUrl = null;
            if ($slug !== '' && isset($labels[$slug])) {
                try {
                    $ordersUrl = route('marketplace.orders', $slug);
                } catch (\Throwable) {
                    $ordersUrl = null;
                }
                if ($rowId > 0) {
                    try {
                        $orderUrl = route('marketplace.orders.show', [
                            'marketplace' => $slug,
                            'order' => $rowId,
                        ]);
                    } catch (\Throwable) {
                        $orderUrl = null;
                    }
                }
            }
            $hit['orders_url'] = $ordersUrl;
            $hit['order_url'] = $orderUrl;
            if (trim((string) ($hit['ch_orders_link'] ?? '')) === '') {
                $hit['ch_orders_link'] = $ordersUrl;
            }
        }
        unset($hit);

        return $found;
    }

    protected function trackingLookupKey(string $tracking): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $tracking) ?? '');
    }

    protected function displayOrderIdFromTrackingHit(object $hit, string $orderCol): string
    {
        $platform = isset($hit->platform_order_no) ? trim((string) $hit->platform_order_no) : '';
        if ($platform !== '') {
            return $platform;
        }
        $primary = trim((string) ($hit->{$orderCol} ?? ''));
        if ($primary !== '') {
            return $primary;
        }
        if ($orderCol !== 'order_id' && isset($hit->order_id)) {
            return trim((string) $hit->order_id);
        }

        return '';
    }

    /**
     * @param  array<string, array<string, mixed>>  $found
     */
    protected function attachSofShowIds(array &$found): void
    {
        $pending = [];
        foreach ($found as $key => $hit) {
            if ((int) ($hit['row_id'] ?? 0) > 0) {
                continue;
            }
            $slug = (string) ($hit['slug'] ?? '');
            $orderId = trim((string) ($hit['order_id'] ?? ''));
            if ($slug === '' || $orderId === '') {
                continue;
            }
            $pending[$slug][$orderId] = $key;
        }

        foreach ($pending as $slug => $orderIds) {
            foreach ($this->sofOrderLocators($slug) as [$table, $col]) {
                $open = [];
                foreach ($orderIds as $orderId => $key) {
                    if ((int) ($found[$key]['row_id'] ?? 0) > 0) {
                        continue;
                    }
                    $open[$orderId] = $key;
                }
                if ($open === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $col) || ! Schema::hasColumn($table, 'id')) {
                    continue;
                }
                foreach (array_chunk(array_keys($open), 400) as $chunk) {
                    try {
                        $rows = DB::table($table)->whereIn($col, $chunk)->get(['id', $col]);
                    } catch (\Throwable) {
                        continue;
                    }
                    foreach ($rows as $row) {
                        $oid = trim((string) ($row->{$col} ?? ''));
                        $id = (int) ($row->id ?? 0);
                        if ($oid === '' || $id <= 0 || ! isset($open[$oid])) {
                            continue;
                        }
                        $found[$open[$oid]]['row_id'] = $id;
                    }
                }
            }
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function sofOrderLocators(string $slug): array
    {
        return match ($slug) {
            'ebay1' => [['ebay1_order_metrics', 'order_id'], ['ebay1_order_metrics', 'order_number']],
            'ebay2' => [['ebay2_order_metrics', 'order_id'], ['ebay2_order_metrics', 'order_number']],
            'ebay3' => [['ebay3_order_metrics', 'order_id'], ['ebay3_order_metrics', 'order_number']],
            'shein' => [['shein_order_metrics', 'order_number'], ['shein_order_metrics', 'order_id']],
            'aliexpress' => [['aliexpress_order_metrics', 'order_id'], ['aliexpress_order_metrics', 'order_number']],
            'alibaba' => [['alibaba_order_metrics', 'order_id']],
            'reverb' => [['reverb_order_metrics', 'order_id']],
            'newegg' => [['newegg_order_metrics', 'order_id']],
            'faire' => [['faire_order_metrics', 'order_id']],
            'topdawg' => [['topdawg_order_metrics', 'order_id']],
            'temu' => [['temu_orders', 'parent_order_sn'], ['temu_orders', 'order_sn']],
            'temu2' => [['temu2_orders', 'parent_order_sn'], ['temu2_orders', 'order_sn']],
            'temu3' => [['temu3_api_orders', 'parent_order_sn'], ['temu3_api_orders', 'order_sn']],
            'tiktok' => [['tiktok_orders', 'order_id']],
            'tiktok2' => [['tiktok2_orders', 'order_id']],
            'purchasingpower' => [['purchasing_power_sales', 'order_number'], ['purchasing_power_sales', 'order_id']],
            'wayfair' => [['wayfair_daily_data', 'po_number']],
            'bestbuy', 'macy' => [['mirakl_daily_data', 'channel_order_id'], ['mirakl_daily_data', 'order_id']],
            'doba' => [['doba_daily_data', 'order_no'], ['doba_daily_data', 'platform_order_no']],
            'amazon' => [['amazon_orders', 'amazon_order_id']],
            default => [],
        };
    }

    /**
     * @return list<array{table: string, order_col: string, slug: string, sof?: bool}>
     */
    protected function trackingToChannelOrderSources(): array
    {
        return [
            ['table' => 'ebay2_order_metrics', 'order_col' => 'order_id', 'slug' => 'ebay2', 'sof' => true],
            ['table' => 'ebay3_order_metrics', 'order_col' => 'order_id', 'slug' => 'ebay3', 'sof' => true],
            ['table' => 'ebay1_order_metrics', 'order_col' => 'order_id', 'slug' => 'ebay1', 'sof' => true],
            ['table' => 'ebay2_daily_data', 'order_col' => 'order_id', 'slug' => 'ebay2'],
            ['table' => 'ebay3_daily_data', 'order_col' => 'order_id', 'slug' => 'ebay3'],
            ['table' => 'temu_orders', 'order_col' => 'parent_order_sn', 'slug' => 'temu', 'sof' => true],
            ['table' => 'temu2_orders', 'order_col' => 'parent_order_sn', 'slug' => 'temu2', 'sof' => true],
            ['table' => 'temu3_api_orders', 'order_col' => 'parent_order_sn', 'slug' => 'temu3', 'sof' => true],
            ['table' => 'temu_daily_data', 'order_col' => 'order_id', 'slug' => 'temu'],
            ['table' => 'temu2_daily_data', 'order_col' => 'order_id', 'slug' => 'temu2'],
            ['table' => 'temu3_daily_data', 'order_col' => 'order_id', 'slug' => 'temu3'],
            ['table' => 'tiktok_orders', 'order_col' => 'order_id', 'slug' => 'tiktok', 'sof' => true],
            ['table' => 'tiktok2_orders', 'order_col' => 'order_id', 'slug' => 'tiktok2', 'sof' => true],
            ['table' => 'tiktok_daily_data', 'order_col' => 'order_id', 'slug' => 'tiktok'],
            ['table' => 'shein_order_metrics', 'order_col' => 'order_number', 'slug' => 'shein', 'sof' => true],
            ['table' => 'shein_daily_data', 'order_col' => 'order_number', 'slug' => 'shein'],
            ['table' => 'aliexpress_order_metrics', 'order_col' => 'order_id', 'slug' => 'aliexpress', 'sof' => true],
            ['table' => 'aliexpress_daily_data', 'order_col' => 'order_id', 'slug' => 'aliexpress'],
            ['table' => 'doba_daily_data', 'order_col' => 'order_no', 'slug' => 'doba', 'sof' => true],
            ['table' => 'purchasing_power_sales', 'order_col' => 'order_number', 'slug' => 'purchasingpower', 'sof' => true],
            ['table' => 'faire_order_metrics', 'order_col' => 'order_id', 'slug' => 'faire', 'sof' => true],
            ['table' => 'reverb_order_metrics', 'order_col' => 'order_id', 'slug' => 'reverb', 'sof' => true],
            ['table' => 'newegg_order_metrics', 'order_col' => 'order_id', 'slug' => 'newegg', 'sof' => true],
            ['table' => 'wayfair_daily_data', 'order_col' => 'po_number', 'slug' => 'wayfair', 'sof' => true],
            ['table' => 'mirakl_daily_data', 'order_col' => 'channel_order_id', 'slug' => 'bestbuy', 'sof' => true],
            ['table' => 'amazon_orders', 'order_col' => 'amazon_order_id', 'slug' => 'amazon', 'sof' => true],
            ['table' => 'walmart_daily_data', 'order_col' => 'customer_order_id', 'slug' => 'walmart'],
        ];
    }

    /**
     * Amazon and eBay keep the tracking number inside the order JSON, so a
     * tracking_number column search never sees the channel order id.
     *
     * @param  array<string, string>  $wanted
     * @param  array<string, array<string, mixed>>  $found
     * @param  array<string, string>  $labels
     * @param  array<string, array<string, mixed>>  $meta
     */
    protected function attachChannelOrdersFromJsonPayloads(array $wanted, array &$found, array $labels, array $meta): void
    {
        $since = now($this->sofTimezone())->subDays(90)->startOfDay();
        foreach ($this->jsonTrackingOrderSources() as $source) {
            $missing = array_diff_key($wanted, $found);
            if ($missing === []) {
                return;
            }
            $table = $source['table'];
            $jsonCol = $source['json'];
            $orderCol = $source['order_col'];
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $jsonCol) || ! Schema::hasColumn($table, $orderCol)) {
                continue;
            }
            $select = ['id', $jsonCol, $orderCol];
            foreach (['order_fallback', 'date_col', 'sku_col', 'qty_col', 'amount_col', 'title_col'] as $name) {
                $col = $source[$name] ?? null;
                if (is_string($col) && $col !== '' && $col !== $orderCol && Schema::hasColumn($table, $col)) {
                    $select[] = $col;
                }
            }
            $slug = (string) $source['slug'];
            $lastId = null;
            $scanned = 0;
            while ($missing !== [] && $scanned < 8000) {
                $query = DB::table($table)->orderByDesc('id')->limit(200);
                if ($lastId !== null) {
                    $query->where('id', '<', $lastId);
                }
                $dateCol = $source['date_col'] ?? null;
                if (is_string($dateCol) && $dateCol !== '' && Schema::hasColumn($table, $dateCol)) {
                    $query->where($dateCol, '>=', $since->toDateTimeString());
                }
                try {
                    $rows = $query->get($select);
                } catch (\Throwable) {
                    break;
                }
                if ($rows->isEmpty()) {
                    break;
                }
                foreach ($rows as $row) {
                    $lastId = (int) ($row->id ?? 0);
                    $scanned++;
                    $tn = $this->trackingNumberFromStoredPayload($slug, $row->{$jsonCol} ?? null);
                    $key = $this->trackingLookupKey((string) $tn);
                    if ($key === '' || ! isset($missing[$key])) {
                        continue;
                    }
                    $orderId = trim((string) ($row->{$orderCol} ?? ''));
                    $fallbackCol = $source['order_fallback'] ?? null;
                    if ($orderId === '' && is_string($fallbackCol) && isset($row->{$fallbackCol})) {
                        $orderId = trim((string) $row->{$fallbackCol});
                    }
                    if ($orderId === '' || $this->trackingLookupKey($orderId) === $key) {
                        continue;
                    }
                    $skuCol = $source['sku_col'] ?? null;
                    $qtyCol = $source['qty_col'] ?? null;
                    $amountCol = $source['amount_col'] ?? null;
                    $titleCol = $source['title_col'] ?? null;
                    $dateValue = is_string($dateCol) ? ($row->{$dateCol} ?? null) : null;
                    $found[$key] = [
                        'slug' => $slug,
                        'label' => $labels[$slug] ?? ucwords(str_replace(['_', '-'], ' ', $slug)),
                        'order_id' => $orderId,
                        'row_id' => (int) ($row->id ?? 0),
                        'channel_id' => $meta[$slug]['channel_id'] ?? null,
                        'ch_orders_link' => $meta[$slug]['ch_orders_link'] ?? null,
                        'sku' => is_string($skuCol) ? trim((string) ($row->{$skuCol} ?? '')) : '',
                        'quantity' => is_string($qtyCol) ? ($row->{$qtyCol} ?? '') : '',
                        'amount' => is_string($amountCol) ? ($row->{$amountCol} ?? null) : null,
                        'order_date' => $dateValue !== null ? $this->formatOrderDate($dateValue) : '',
                        'display_title' => is_string($titleCol) ? trim((string) ($row->{$titleCol} ?? '')) : '',
                    ];
                    unset($missing[$key]);
                }
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function jsonTrackingOrderSources(): array
    {
        return [
            ['table' => 'amazon_orders', 'json' => 'raw_data', 'order_col' => 'amazon_order_id', 'date_col' => 'order_date', 'amount_col' => 'total_amount', 'slug' => 'amazon'],
            ['table' => 'ebay1_order_metrics', 'json' => 'raw_payload', 'order_col' => 'order_number', 'order_fallback' => 'order_id', 'date_col' => 'order_date', 'sku_col' => 'sku', 'qty_col' => 'quantity', 'amount_col' => 'amount', 'title_col' => 'display_title', 'slug' => 'ebay1'],
            ['table' => 'ebay2_order_metrics', 'json' => 'raw_payload', 'order_col' => 'order_number', 'order_fallback' => 'order_id', 'date_col' => 'order_date', 'sku_col' => 'sku', 'qty_col' => 'quantity', 'amount_col' => 'amount', 'title_col' => 'display_title', 'slug' => 'ebay2'],
            ['table' => 'ebay3_order_metrics', 'json' => 'raw_payload', 'order_col' => 'order_number', 'order_fallback' => 'order_id', 'date_col' => 'order_date', 'sku_col' => 'sku', 'qty_col' => 'quantity', 'amount_col' => 'amount', 'title_col' => 'display_title', 'slug' => 'ebay3'],
            ['table' => 'tiktok_orders', 'json' => 'raw_json', 'order_col' => 'order_id', 'date_col' => 'order_created_at', 'sku_col' => 'seller_sku', 'qty_col' => 'quantity', 'amount_col' => 'order_amount', 'title_col' => 'product_name', 'slug' => 'tiktok'],
            ['table' => 'tiktok2_orders', 'json' => 'raw_json', 'order_col' => 'order_id', 'date_col' => 'order_created_at', 'sku_col' => 'seller_sku', 'qty_col' => 'quantity', 'amount_col' => 'order_amount', 'title_col' => 'product_name', 'slug' => 'tiktok2'],
        ];
    }

    protected function trackingNumberFromStoredPayload(string $slug, mixed $payload): string
    {
        $tn = $this->extractTrackingNumber($slug, $payload);
        if (is_string($tn) && trim($tn) !== '') {
            return trim($tn);
        }
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($payload)) {
            return '';
        }
        $deep = $this->extractTrackingNumberDeep($payload);

        return is_string($deep) ? trim($deep) : '';
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, array<string, mixed>>  $ordersByTracking
     * @return array<string, mixed>
     */
    protected function fillNotAuthorizedChannelOrder(array $row, array $ordersByTracking): array
    {
        $key = $this->trackingLookupKey((string) ($row['tracking_number'] ?? ''));
        $hit = $key !== '' ? ($ordersByTracking[$key] ?? null) : null;
        $orderId = trim((string) ($hit['order_id'] ?? ''));
        if ($hit === null || $orderId === '' || $this->trackingLookupKey($orderId) === $key) {
            $row['mm_slug'] = '';
            $row['channel_label'] = '';
            $row['order_id'] = '';
            $row['order_number'] = '';

            return $row;
        }

        $row['mm_slug'] = (string) ($hit['slug'] ?? '');
        $row['channel_label'] = (string) ($hit['label'] ?? '');
        $row['order_id'] = $orderId;
        $row['order_number'] = $orderId;
        $row['row_id'] = (int) ($hit['row_id'] ?? 0);
        $row['show_id'] = (int) ($hit['row_id'] ?? 0);
        $row['channel_id'] = $hit['channel_id'] ?? null;
        $row['ch_orders_link'] = $hit['ch_orders_link'] ?? null;
        $row['orders_url'] = $hit['orders_url'] ?? null;
        $row['order_url'] = $hit['order_url'] ?? null;
        $sku = trim((string) ($hit['sku'] ?? ''));
        if ($sku !== '') {
            $row['sku'] = $sku;
        }
        if (isset($hit['quantity']) && $hit['quantity'] !== '' && $hit['quantity'] !== null) {
            $row['quantity'] = $hit['quantity'];
        }
        if (array_key_exists('amount', $hit) && $hit['amount'] !== null && $hit['amount'] !== '') {
            $row['amount'] = $hit['amount'];
        }
        $orderDate = trim((string) ($hit['order_date'] ?? ''));
        if ($orderDate !== '') {
            $row['order_date'] = $orderDate;
        }
        $title = trim((string) ($hit['display_title'] ?? ''));
        if ($title !== '') {
            $row['display_title'] = $title;
        }

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function notAuthorizedTrackingRows(): array
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return [];
        }

        $records = $this->notAuthorizedTrackingQuery()->orderByDesc('shipment_checked_at')->get();
        $trackingNumbers = [];
        foreach ($records as $record) {
            $tn = trim((string) ($record->tracking_number ?? ''));
            if ($tn !== '') {
                $trackingNumbers[] = $tn;
            }
        }
        $ordersByTracking = $this->channelOrdersByTrackingNumber($trackingNumbers);

        $rows = [];
        foreach ($records as $record) {
            $tn = trim((string) ($record->tracking_number ?? ''));
            if ($tn === '') {
                continue;
            }
            $detail = trim((string) ($record->shipment_status_detail ?? ''));
            if (! ShipmentTrackingService::isUnusableProviderFailure($detail)) {
                continue;
            }
            $carrier = trim((string) ($record->carrier ?? ''));
            $checked = $this->formatOrderDate($record->shipment_checked_at ?? null);
            $rows[] = $this->fillNotAuthorizedChannelOrder([
                'id' => 'not-auth-'.$tn,
                'mm_slug' => '',
                'channel_label' => '',
                'order_id' => '',
                'order_number' => '',
                'order_date' => $checked,
                'updated_at' => $checked,
                'status' => 'Not Authorized',
                'status_label' => 'Not Authorized',
                'sku' => '',
                'display_title' => $detail,
                'quantity' => '',
                'amount' => null,
                'tracking_number' => $tn,
                'tracking_company' => $carrier !== '' ? $carrier : 'USPS',
                'shipment_status' => (string) ($record->shipment_status ?? ''),
                'shipment_status_detail' => $detail,
            ], $ordersByTracking);
        }

        return $rows;
    }

    protected function notAuthorizedTrackingQuery()
    {
        [$from, $to] = $this->resolveOrderDateRange();
        $bounds = $this->californiaSqlBounds($from, $to);

        return DB::table('carrier_tracking_statuses')
            ->where(function ($q) {
                $q->where('shipment_status_detail', 'like', '%not authorized%')
                    ->orWhere('shipment_status_detail', 'like', '%Tracking API Access%');
            })
            ->where('created_at', '>=', $bounds['from_dt'])
            ->where('created_at', '<=', $bounds['to_dt']);
    }

    /**
     * Tracking numbers the carrier has accepted as a label but has not scanned.
     * Used for the summary badge before the No Scan tab hydrates order rows.
     */
    protected function awaitingCarrierTrackingCount(): int
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return 0;
        }

        try {
            $since = now()->subDays(30);

            return (int) DB::table('carrier_tracking_statuses')
                ->where(function ($q) {
                    $q->whereIn('shipment_status', [
                        ShipmentTrackingService::STATUS_INFO_RECEIVED,
                        ShipmentTrackingService::STATUS_PENDING,
                    ])->orWhere(function ($q2) {
                        $q2->where('shipment_status', ShipmentTrackingService::STATUS_EXCEPTION)
                            ->where('shipment_status_detail', 'like', '%not Received the Package%');
                    });
                })
                ->where(function ($q) use ($since) {
                    $q->where('shipment_checked_at', '>=', $since)
                        ->orWhere('updated_at', '>=', $since);
                })
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Carrier has the package and it is not delivered.
     *
     * @return list<array<string, mixed>>
     */
    protected function invoicedTrackedForInTransit(): array
    {
        return array_values(array_filter(
            $this->invoicedRowsWithTracking(),
            function (array $r): bool {
                if ($this->rowLooksDelivered($r)) {
                    return false;
                }
                $status = (string) ($r['shipment_status'] ?? '');

                return $this->rowDisplayedAsInTransit($r) || in_array($status, [
                    ShipmentTrackingService::STATUS_IN_TRANSIT,
                    ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
                    ShipmentTrackingService::STATUS_PICKUP,
                ], true);
            }
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function invoicedTrackedForDelivered(): array
    {
        return array_values(array_filter(
            $this->invoicedRowsWithTracking(),
            fn (array $r) => $this->rowLooksDelivered($r)
        ));
    }

    /**
     * Count of marketplace orders in the last 30 days (All Order tab).
     */
    protected function allOrdersCount(): int
    {
        return $this->countAllOrders(
            fn (string $slug) => $this->scopedToLast30Days($this->allOrdersQuery($slug), $slug)
        );
    }

    /**
     * Apply shared order-date range filter (request date_from/date_to, default last 30 days).
     */
    protected function scopedToLast30Days(?Builder $query, string $slug): ?Builder
    {
        if ($query === null) {
            return null;
        }

        [$from, $to] = $this->resolveOrderDateRange();

        return $this->applyOrderDateRangeFilter($query, $from, $to, $slug);
    }

    /**
     * Resolve the active order date window in Eastern (America/New_York).
     * Request date_from / date_to are treated as EST/EDT calendar dates (YYYY-MM-DD).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolveOrderDateRange(): array
    {
        $tz = $this->sofTimezone();
        $fromRaw = trim((string) request()->input('date_from', ''));
        $toRaw = trim((string) request()->input('date_to', ''));

        $from = $this->parseCaliforniaDateInput($fromRaw, now($tz)->subDays(30)->startOfDay());
        $to = $this->parseCaliforniaDateInput($toRaw, now($tz)->endOfDay(), true);

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $earliest = now($tz)->subDays(30)->startOfDay();
        if ($from->lt($earliest)) {
            $from = $earliest;
        }

        return [$from, $to];
    }

    /**
     * Parse YYYY-MM-DD (or datetime) as an Eastern calendar bound.
     */
    protected function parseCaliforniaDateInput(string $raw, Carbon $fallback, bool $endOfDay = false): Carbon
    {
        $tz = $this->sofTimezone();
        $raw = trim($raw);
        if ($raw === '') {
            return $fallback->copy()->timezone($tz);
        }

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
                $dt = Carbon::createFromFormat('Y-m-d', $raw, $tz);
            } else {
                $dt = Carbon::parse($raw, $tz);
            }

            return $endOfDay ? $dt->endOfDay() : $dt->startOfDay();
        } catch (\Throwable) {
            return $fallback->copy()->timezone($tz);
        }
    }

    /**
     * SQL bounds: date columns use Eastern calendar days; datetime columns use
     * app-storage wall clocks (naive Pacific) covering the same EST/EDT window.
     *
     * @return array{from: Carbon, to: Carbon, from_date: string, to_date: string, from_dt: string, to_dt: string}
     */
    protected function californiaSqlBounds(Carbon $from, Carbon $to, ?string $storageTz = null): array
    {
        $displayTz = $this->sofTimezone();
        $storageTz = $storageTz ?: $this->sofStorageTimezone();
        $fromEst = $from->copy()->timezone($displayTz)->startOfDay();
        $toEst = $to->copy()->timezone($displayTz)->endOfDay();
        $fromStored = $fromEst->copy()->timezone($storageTz);
        $toStored = $toEst->copy()->timezone($storageTz);

        return [
            'from' => $fromEst,
            'to' => $toEst,
            'from_date' => $fromEst->toDateString(),
            'to_date' => $toEst->toDateString(),
            'from_dt' => $fromStored->format('Y-m-d H:i:s'),
            'to_dt' => $toStored->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Restrict by channel order-date column to [from, to] inclusive (Eastern days).
     */
    protected function applyOrderDateRangeFilter(Builder $query, Carbon $from, Carbon $to, string $slug): Builder
    {
        $b = $this->californiaSqlBounds($from, $to);
        $fromDate = $b['from_date'];
        $toDate = $b['to_date'];
        $fromDt = $b['from_dt'];
        $toDt = $b['to_dt'];

        return match ($slug) {
            'amazon', 'ebay1', 'ebay2', 'ebay3', 'faire' => $query
                ->where('order_date', '>=', $from->copy()->utc()->format('Y-m-d H:i:s'))
                ->where('order_date', '<=', $to->copy()->utc()->format('Y-m-d H:i:s')),
            'temu', 'temu2' => $query->where(function (Builder $q) use ($fromDt, $toDt) {
                $q->where(function (Builder $q2) use ($fromDt, $toDt) {
                    $q2->where('parent_order_time', '>=', $fromDt)
                        ->where('parent_order_time', '<=', $toDt);
                })->orWhere(function (Builder $q2) use ($fromDt, $toDt) {
                    $q2->whereNull('parent_order_time')
                        ->where('order_update_time', '>=', $fromDt)
                        ->where('order_update_time', '<=', $toDt);
                });
            }),
            'bestbuy', 'macy' => $query->where(function (Builder $q) use ($fromDt, $toDt) {
                $q->where(function (Builder $q2) use ($fromDt, $toDt) {
                    $q2->where('order_created_at', '>=', $fromDt)
                        ->where('order_created_at', '<=', $toDt);
                })->orWhere(function (Builder $q2) use ($fromDt, $toDt) {
                    $q2->whereNull('order_created_at')
                        ->where('order_updated_at', '>=', $fromDt)
                        ->where('order_updated_at', '<=', $toDt);
                });
            }),
            // date_created is a UTC wall clock, so the Eastern day bounds are compared in UTC.
            'purchasingpower' => $query
                ->where('date_created', '>=', $from->copy()->utc()->format('Y-m-d H:i:s'))
                ->where('date_created', '<=', $to->copy()->utc()->format('Y-m-d H:i:s')),
            'wayfair' => $query->whereDate('po_date', '>=', $fromDate)->whereDate('po_date', '<=', $toDate),
            'shein' => (function () use ($query, $from, $to) {
                $shein = $this->californiaSqlBounds($from, $to, SheinApiService::API_TIMEZONE);

                return $query->where('order_date', '>=', $shein['from_dt'])
                    ->where('order_date', '<=', $shein['to_dt']);
            })(),
            'doba' => $query->where('order_time', '>=', $fromDt)->where('order_time', '<=', $toDt),
            // TikTok times are stored as UTC wall-clock, so the Eastern day bounds are compared in UTC.
            'tiktok', 'tiktok2' => $query->where(function (Builder $q) use ($from, $to) {
                $fromUtc = $from->copy()->utc()->format('Y-m-d H:i:s');
                $toUtc = $to->copy()->utc()->format('Y-m-d H:i:s');
                $q->where(function (Builder $q2) use ($fromUtc, $toUtc) {
                    $q2->where('order_created_at', '>=', $fromUtc)
                        ->where('order_created_at', '<=', $toUtc);
                })->orWhere(function (Builder $q2) use ($fromUtc, $toUtc) {
                    $q2->whereNull('order_created_at')
                        ->where('order_updated_at', '>=', $fromUtc)
                        ->where('order_updated_at', '<=', $toUtc);
                });
            }),
            default => $query->where(function (Builder $q) use ($fromDate, $toDate, $fromDt, $toDt) {
                $q->where(function (Builder $q2) use ($fromDate, $toDate) {
                    $q2->whereNotNull('order_date')
                        ->whereDate('order_date', '>=', $fromDate)
                        ->whereDate('order_date', '<=', $toDate);
                })->orWhere(function (Builder $q2) use ($fromDt, $toDt) {
                    $q2->whereNull('order_date')
                        ->where('updated_at', '>=', $fromDt)
                        ->where('updated_at', '<=', $toDt);
                });
            }),
        };
    }

    /**
     * Restrict to orders on/after $since by channel order-date column.
     */
    protected function applyLast30DaysFilter(Builder $query, mixed $since, string $slug): Builder
    {
        $tz = $this->sofTimezone();
        $from = $since instanceof Carbon
            ? $since->copy()->timezone($tz)->startOfDay()
            : Carbon::parse((string) $since, $tz)->startOfDay();
        $to = now($tz)->endOfDay();

        return $this->applyOrderDateRangeFilter($query, $from, $to, $slug);
    }

    /**
     * Restrict to rows updated/touched since $since (Label Created / No Scan / Shipped-Received windows).
     */
    protected function applyUpdatedSinceFilter(Builder $query, mixed $since, string $slug): Builder
    {
        return match ($slug) {
            'amazon' => $query->where('updated_at', '>=', $since),
            'temu', 'temu2' => $query->where(function (Builder $q) use ($since) {
                $q->where('order_update_time', '>=', $since)
                    ->orWhere('parent_order_time', '>=', $since);
            }),
            'bestbuy', 'macy' => $query->where(function (Builder $q) use ($since) {
                $q->where('order_updated_at', '>=', $since)
                    ->orWhere('order_created_at', '>=', $since);
            }),
            'purchasingpower' => $query->where(function (Builder $q) use ($since) {
                $q->where('updated_at', '>=', $since)->orWhere('date_created', '>=', $since);
            }),
            'wayfair' => $query->where(function (Builder $q) use ($since) {
                $q->where('updated_at', '>=', $since)->orWhere('po_date', '>=', $since);
            }),
            'doba' => $query->where(function (Builder $q) use ($since) {
                $q->where('updated_at', '>=', $since)->orWhere('order_time', '>=', $since);
            }),
            default => $query->where('updated_at', '>=', $since),
        };
    }

    protected function orderDateColumn(string $slug): ?string
    {
        return match ($slug) {
            'amazon' => 'order_date',
            'temu', 'temu2' => 'parent_order_time',
            'bestbuy', 'macy' => 'order_created_at',
            'purchasingpower' => 'date_created',
            'wayfair' => 'po_date',
            'doba' => 'order_time',
            'tiktok', 'tiktok2' => 'order_created_at',
            default => 'order_date',
        };
    }

    protected function orderUpdatedColumn(string $slug): ?string
    {
        return match ($slug) {
            'amazon' => 'updated_at',
            'temu', 'temu2' => 'order_update_time',
            'bestbuy', 'macy' => 'order_updated_at',
            'purchasingpower', 'wayfair', 'doba' => 'updated_at',
            'tiktok', 'tiktok2' => 'order_updated_at',
            default => 'updated_at',
        };
    }

    /**
     * @param  callable(string): (?Builder)  $queryForSlug
     */
    protected function countAllOrders(callable $queryForSlug): int
    {
        $total = 0;

        foreach (MarketplaceManagerRegistry::slugs() as $slug) {
            $query = $queryForSlug($slug);
            if ($query === null) {
                continue;
            }

            try {
                $total += (int) $query->count();
            } catch (\Throwable) {
                // skip channel on query failure
            }
        }

        return $total;
    }

    /**
     * @param  callable(string): (?Builder)  $queryForSlug
     */
    protected function countOrdersLast24Hours(callable $queryForSlug): int
    {
        $since = now()->subDay();
        $total = 0;

        foreach (MarketplaceManagerRegistry::slugs() as $slug) {
            $query = $queryForSlug($slug);
            if ($query === null) {
                continue;
            }

            try {
                $total += (int) $this->applyUpdatedSinceFilter($query, $since, $slug)->count();
            } catch (\Throwable) {
                // skip channel on query failure
            }
        }

        return $total;
    }

    /**
     * Label Created / No Scan rows for a marketplace
     * (excludes Shipped / Received → Shipped/Received tab, Invoiced → Invoiced, Delivered → Delivered).
     */
    protected function fulfilledOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        return match ($slug) {
            'ebay1', 'ebay2', 'ebay3' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['FULFILLED']),
            // Shein / Ali / TopDawg / Mirakl "Shipped" → Shipped/Received tab
            'shein', 'aliexpress', 'alibaba', 'topdawg', 'bestbuy', 'macy' => null,
            'reverb' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['picked_up']),
            'amazon' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) IN (?, ?)", ['SHIPPED', 'PARTIALLYSHIPPED'])
                ->when(Schema::hasColumn('amazon_orders', 'fulfillment_channel'), function (Builder $q) {
                    $q->where(function (Builder $q2) {
                        $q2->whereNull('fulfillment_channel')
                            ->orWhereRaw("UPPER(TRIM(fulfillment_channel)) != ?", ['AFN']);
                    });
                }),
            'temu', 'temu2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(parent_order_status_text, order_status_text, ''))) IN (?, ?)",
                ['SHIPPED', 'PARTIALLY_SHIPPED']
            ),
            'tiktok', 'tiktok2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(order_status, ''))) IN (?, ?)",
                ['AWAITING_COLLECTION', 'PARTIALLY_SHIPPING']
            ),
            // Mirakl SHIPPING is still unshipped (Pending). Doba in-transit uses its own query.
            'purchasingpower', 'doba', 'wayfair' => null,
            default => null,
        };
    }

    /**
     * In Transit — carrier / marketplace in-transit statuses.
     */
    protected function inTransitOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        return match ($slug) {
            'doba' => $base->whereRaw($this->dobaInTransitStatusSql()),
            // Mirakl SHIPPING means the seller still has to ship — Pending, not In Transit.
            'tiktok', 'tiktok2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(order_status, ''))) = ?",
                ['IN_TRANSIT']
            ),
            default => null,
        };
    }

    /**
     * Shipped/Received tab statuses (Received → same Received by carrier tab via inReceivedOrdersQuery).
     */
    protected function scanDoneOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        return match ($slug) {
            'shein' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['shipped']),
            'reverb' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['shipped']),
            'aliexpress', 'alibaba' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(status, ''))) = ?",
                ['WAIT_BUYER_ACCEPT_GOODS']
            ),
            'topdawg' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['shipped']),
            'purchasingpower' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(status, ''))) = ?",
                ['SHIPPED']
            ),
            'bestbuy', 'macy' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['SHIPPED']),
            'doba' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(order_status, ''))) IN (?, ?)",
                ['CLOSED', 'SHIPPED']
            )->whereRaw(
                'LOWER(TRIM(COALESCE(order_type, \'\'))) != ?',
                [self::DOBA_PREPAID_ORDER_TYPE]
            ),
            default => null,
        };
    }

    /**
     * In Received — status Received across MM channels.
     */
    protected function inReceivedOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        return match ($slug) {
            'shein', 'reverb' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['received']),
            'purchasingpower' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['RECEIVED']),
            'bestbuy', 'macy' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['RECEIVED']),
            'ebay1', 'ebay2', 'ebay3', 'newegg', 'wayfair', 'amazon', 'temu', 'temu2', 'faire',
            'aliexpress', 'alibaba', 'topdawg', 'doba' => null,
            default => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['received']),
        };
    }

    /**
     * Invoiced — Newegg status 3 (and any literal "Invoiced" status).
     */
    protected function invoicedOrdersQuery(string $slug): ?Builder
    {
        return match ($slug) {
            // Newegg: 3 = Invoiced.
            'newegg' => Schema::hasTable('newegg_order_metrics')
                ? NeweggOrderMetric::query()->whereIn('status', ['3', 3])
                : null,
            default => null,
        };
    }

    /**
     * Delivered — delivered / completed across MM channels (Received → Received by carrier tab).
     */
    protected function deliveredOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        return match ($slug) {
            'faire' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['DELIVERED']),
            // Shein / Reverb Received → Received by carrier tab
            'shein', 'reverb' => null,
            'ebay1', 'ebay2', 'ebay3', 'newegg', 'wayfair', 'amazon' => null,
            'aliexpress', 'alibaba' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(status, ''))) IN (?, ?, ?)",
                ['FINISH', 'BUYER_ACCEPT_GOODS', 'TRADE_FINISHED']
            ),
            'topdawg' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['delivered']),
            'temu', 'temu2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(parent_order_status_text, order_status_text, ''))) IN (?, ?)",
                ['DELIVERED', 'PARTIALLY_DELIVERED']
            ),
            'purchasingpower', 'bestbuy', 'macy' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(status, ''))) IN (?, ?)",
                ['CLOSED', 'DELIVERED']
            ),
            'doba' => $base->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) = ?", ['COMPLETED']),
            default => $base->whereRaw(
                "LOWER(TRIM(COALESCE(status, ''))) = ?",
                ['delivered']
            ),
        };
    }

    /**
     * All orders for a marketplace (no status filter).
     */
    protected function allOrdersQuery(string $slug): ?Builder
    {
        return match ($slug) {
            'ebay1' => Schema::hasTable('ebay1_order_metrics') ? Ebay1OrderMetric::query() : null,
            'ebay2' => Schema::hasTable('ebay2_order_metrics') ? Ebay2OrderMetric::query() : null,
            'ebay3' => Schema::hasTable('ebay3_order_metrics') ? Ebay3OrderMetric::query() : null,
            'shein' => Schema::hasTable('shein_order_metrics') ? SheinOrderMetric::query() : null,
            'reverb' => Schema::hasTable('reverb_order_metrics') ? ReverbOrderMetric::query() : null,
            'aliexpress' => Schema::hasTable('aliexpress_order_metrics') ? AliexpressOrderMetric::query() : null,
            'alibaba' => Schema::hasTable('alibaba_order_metrics') ? AlibabaOrderMetric::query() : null,
            'newegg' => Schema::hasTable('newegg_order_metrics') ? NeweggOrderMetric::query() : null,
            'faire' => Schema::hasTable('faire_order_metrics') ? FaireOrderMetric::query() : null,
            'topdawg' => Schema::hasTable('topdawg_order_metrics') ? TopDawgOrderMetric::query() : null,
            'amazon' => Schema::hasTable('amazon_orders')
                ? AmazonOrder::query()->with('items')
                : null,
            'temu' => Schema::hasTable('temu_orders') ? TemuOrder::query() : null,
            'temu2' => Schema::hasTable('temu2_orders') ? Temu2Order::query() : null,
            'purchasingpower' => Schema::hasTable('purchasing_power_sales') ? PurchasingPowerSale::query() : null,
            'wayfair' => Schema::hasTable('wayfair_daily_data') ? WayfairDailyData::query() : null,
            'bestbuy' => Schema::hasTable('mirakl_daily_data') ? BestBuyOrderMetric::query() : null,
            'macy' => Schema::hasTable('mirakl_daily_data') ? MacyOrderMetric::query() : null,
            'doba' => Schema::hasTable('doba_daily_data') ? DobaDailyData::query() : null,
            'tiktok' => Schema::hasTable('tiktok_orders')
                ? TiktokOrder::query()->where(function (Builder $q) {
                    $q->whereNull('line_item_id')->orWhere('line_item_id', '!=', '__order__');
                })
                : null,
            'tiktok2' => Schema::hasTable('tiktok2_orders')
                ? Tiktok2Order::query()->where(function (Builder $q) {
                    $q->whereNull('line_item_id')->orWhere('line_item_id', '!=', '__order__');
                })
                : null,
            default => null,
        };
    }

    /**
     * Fulfillment-pending rows for a marketplace (mirrors orders-page Pending badge).
     */
    protected function pendingOrdersQuery(string $slug): ?Builder
    {
        $base = $this->allOrdersQuery($slug);
        if ($base === null) {
            return null;
        }

        $query = match ($slug) {
            'ebay1', 'ebay2', 'ebay3' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['NOT_STARTED']),
            'shein' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) IN (?, ?)", ['pending', 'to be shipped'])
                // Shein-fulfilled lines are not warehouse pending.
                ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) NOT LIKE ?", ['%by shein%']),
            'reverb' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) = ?", ['paid']),
            'aliexpress', 'alibaba' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['WAIT_SELLER_SEND_GOODS']),
            'newegg' => $base->whereIn('status', ['0', 0]),
            'faire' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) IN (?, ?)", ['PROCESSING', 'NEW']),
            'amazon' => $base->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['UNSHIPPED'])
                ->when(Schema::hasColumn('amazon_orders', 'fulfillment_channel'), function (Builder $q) {
                    $q->where(function (Builder $q2) {
                        $q2->whereNull('fulfillment_channel')
                            ->orWhereRaw("UPPER(TRIM(fulfillment_channel)) != ?", ['AFN']);
                    });
                }),
            'topdawg' => $base->whereRaw(
                "LOWER(TRIM(COALESCE(status, ''))) IN (?, ?, ?)",
                ['pending', 'processing', 'saved']
            ),
            'temu', 'temu2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(parent_order_status_text, order_status_text, ''))) IN (?, ?)",
                ['UN_SHIPPING', 'PENDING']
            ),
            'purchasingpower', 'bestbuy', 'macy' => $base->where(function (Builder $q) {
                // Mirakl SHIPPING / TO_COLLECT = accepted, still needs a label.
                $q->whereRaw(
                    "UPPER(TRIM(COALESCE(status, ''))) IN (?, ?, ?)",
                    ['SHIPPING', 'TO_COLLECT', 'AWAITING_SHIPMENT']
                )->orWhereRaw("LOWER(TRIM(COALESCE(status, ''))) LIKE ?", ['%awaiting shipment%']);
            }),
            'wayfair' => $base->whereRaw("LOWER(TRIM(COALESCE(status, ''))) IN (?, ?)", ['open', 'accepted'])
                ->when(
                    Schema::hasColumn('wayfair_daily_data', 'packing_slip_url')
                    || Schema::hasColumn('wayfair_daily_data', 'carrier_code'),
                    function (Builder $q) {
                        // Wayfair keeps status=open after the packing slip / carrier is assigned.
                        $q->where(function (Builder $inner) {
                            if (Schema::hasColumn('wayfair_daily_data', 'packing_slip_url')) {
                                $inner->where(function (Builder $q2) {
                                    $q2->whereNull('packing_slip_url')->orWhere('packing_slip_url', '');
                                });
                            }
                            if (Schema::hasColumn('wayfair_daily_data', 'carrier_code')) {
                                $inner->where(function (Builder $q2) {
                                    $q2->whereNull('carrier_code')->orWhere('carrier_code', '');
                                });
                            }
                        });
                    }
                ),
            'doba' => $base->whereRaw("UPPER(TRIM(COALESCE(order_status, ''))) = ?", ['UNSHIPPED'])
                ->whereRaw(
                    'LOWER(TRIM(COALESCE(order_type, \'\'))) != ?',
                    [self::DOBA_PREPAID_ORDER_TYPE]
                ),
            // AWAITING_COLLECTION / PARTIALLY_SHIPPING already have a label or a shipment.
            'tiktok', 'tiktok2' => $base->whereRaw(
                "UPPER(TRIM(COALESCE(order_status, ''))) = ?",
                ['AWAITING_SHIPMENT']
            ),
            default => null,
        };

        return $this->excludeCancelledOrdersFromPendingQuery($query, $slug);
    }

    /**
     * Drop cancelled / voided marketplace statuses from the Pending query.
     */
    protected function excludeCancelledOrdersFromPendingQuery(?Builder $query, string $slug): ?Builder
    {
        if ($query === null) {
            return null;
        }

        $table = $query->getModel()->getTable();
        $cols = match ($slug) {
            'doba' => ['order_status'],
            'temu', 'temu2' => ['parent_order_status_text', 'order_status_text'],
            'tiktok', 'tiktok2' => ['order_status'],
            default => ['status'],
        };
        foreach ($cols as $col) {
            if (! Schema::hasColumn($table, $col)) {
                continue;
            }
            $query->whereRaw("UPPER(TRIM(COALESCE(`{$col}`, ''))) NOT LIKE ?", ['%CANCEL%']);
        }

        if (in_array($slug, ['ebay1', 'ebay2', 'ebay3'], true) && Schema::hasColumn($table, 'raw_payload')) {
            $query->where(function (Builder $q) {
                $q->whereNull('raw_payload')
                    ->orWhere(function (Builder $inner) {
                        $inner->whereRaw(
                            "UPPER(TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.cancelStatus.cancelState')), ''))) NOT IN (?, ?, ?, ?)",
                            ['CANCELED', 'CANCELLED', 'CANCEL_REQUESTED', 'CANCELLATION_REQUESTED']
                        )->whereRaw(
                            "UPPER(TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.orderPaymentStatus')), JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.paymentSummary.paymentStatus')), ''))) NOT IN (?, ?)",
                            ['FULLY_REFUNDED', 'REFUNDED']
                        );
                    });
            });
        }

        if ($slug === 'amazon' && Schema::hasColumn($table, 'raw_data')) {
            $query->where(function (Builder $q) {
                $q->whereNull('raw_data')
                    ->orWhereRaw(
                        "UPPER(TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(raw_data, '$.OrderStatus')), ''))) NOT IN (?, ?)",
                        ['CANCELED', 'CANCELLED']
                    );
            });
        }

        if (in_array($slug, ['aliexpress', 'alibaba'], true) && Schema::hasColumn($table, 'raw_payload')) {
            $query->where(function (Builder $q) {
                $q->whereNull('raw_payload')
                    ->orWhere(function (Builder $inner) {
                        $inner->whereRaw(
                            "UPPER(TRIM(COALESCE(
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order.order_status')),
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order_status')),
                                ''
                            ))) NOT LIKE ?",
                            ['%CANCEL%']
                        )->whereRaw(
                            "UPPER(TRIM(COALESCE(
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order.order_status')),
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order_status')),
                                ''
                            ))) NOT IN (?, ?)",
                            ['CLOSED', 'CLOSE']
                        )->whereRaw(
                            "UPPER(TRIM(COALESCE(
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order.refund_status')),
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.refund_status')),
                                JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.order.refund_info.refund_status')),
                                ''
                            ))) NOT IN (?, ?, ?, ?, ?, ?)",
                            ['REFUND_OK', 'WAIT_REFUND', 'IN_REFUND', 'REFUND_SUCCESS', 'FULLY_REFUNDED', 'REFUNDED']
                        );
                    });
            });
        }

        return $query;
    }

    /**
     * Normalize heterogeneous marketplace order models into a common field bag.
     *
     * @return array{
     *   status: string,
     *   order_date: mixed,
     *   updated_at: mixed,
     *   sku: string,
     *   display_title: string,
     *   quantity: int,
     *   amount: mixed,
     *   order_id: string,
     *   order_number: string,
     *   import_status: string,
     *   shopify_order_id: string,
     *   raw_payload: mixed,
     *   tracking_number: ?string,
     *   show_id: int
     * }
     */
    protected function normalizeOrderFields(string $slug, object $order): array
    {
        return match ($slug) {
            'amazon' => (function () use ($order) {
                $items = $order->relationLoaded('items') ? $order->items : collect();
                $skus = $items->pluck('sku')->map(fn ($s) => trim((string) $s))->filter()->unique()->values();
                $titles = $items->pluck('title')->map(fn ($s) => trim((string) $s))->filter()->values();
                $qty = (int) $items->sum(fn ($i) => (int) ($i->quantity ?? 0));
                $sku = $skus->isEmpty() ? '' : (string) $skus->first();
                if ($skus->count() > 1) {
                    $sku .= ' +'.($skus->count() - 1);
                }
                $local = $order->localTracking();
                $tn = trim((string) ($local['tracking'] ?? ''));
                $carrier = trim((string) ($local['carrier'] ?? ''));
                // What one unit really sold for (ItemPrice, no sales tax): only for a single-line order, so a
                // multi-SKU order is never priced with another SKU's money. The order total includes tax.
                $unitPaid = null;
                if ($items->count() === 1) {
                    $line = $items->first();
                    $lineQty = max(1, (int) ($line->quantity ?? 1));
                    $linePrice = is_numeric($line->price ?? null) ? (float) $line->price : 0.0;
                    if ($linePrice > 0) {
                        $unitPaid = round($linePrice / $lineQty, 2);
                    }
                }

                return [
                    'status' => (string) ($order->status ?? ''),
                    'order_date' => $order->order_date ?? null,
                    'updated_at' => $order->updated_at ?? null,
                    'unit_price_paid' => $unitPaid,
                    'sku' => $sku,
                    'display_title' => (string) ($titles->first() ?? ''),
                    'quantity' => $qty > 0 ? $qty : 1,
                    'amount' => is_numeric($order->total_amount ?? null) ? (float) $order->total_amount : null,
                    'order_id' => (string) ($order->amazon_order_id ?? ''),
                    'order_number' => (string) ($order->amazon_order_id ?? ''),
                    'import_status' => (string) ($order->import_status ?? ''),
                    'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                    'raw_payload' => $order->raw_data ?? null,
                    'tracking_number' => $tn !== '' ? $tn : null,
                    'tracking_company' => $carrier !== '' ? $carrier : null,
                    'show_id' => (int) $order->id,
                ];
            })(),
            'temu', 'temu2' => [
                'status' => (string) ($order->parent_order_status_text ?: $order->order_status_text ?: ''),
                'order_date' => $order->parent_order_time ?? null,
                'updated_at' => $order->order_update_time ?? $order->updated_at ?? null,
                'sku' => $order instanceof Temu2Order
                    ? (string) ($order->resolvedShopifySku() ?: $order->display_sku ?: $order->ext_code ?: $order->product_sku_id ?: '')
                    : (string) ($order->display_sku ?: $order->ext_code ?: $order->product_sku_id ?: ''),
                'catalog_sku' => (string) ($order->ext_code ?: $order->display_sku ?: $order->product_sku_id ?: ''),
                'display_sku' => (string) ($order->display_sku ?? ''),
                'display_title' => (string) ($order->goods_name ?? ''),
                'quantity' => (int) ($order->quantity ?? 1),
                'amount' => $this->firstPositiveAmount(
                    $order->order_base_amount ?? null,
                    $order->order_total_amount ?? null,
                    TemuOrderAmountParser::amountFromOrder($order)
                ),
                // Prefer parent PO (matches Temu API / Sites order_id).
                'order_id' => (string) ($order->parent_order_sn ?: $order->order_sn ?: ''),
                'order_number' => (string) ($order->parent_order_sn ?: $order->order_sn ?: ''),
                'import_status' => (string) ($order->import_status ?? ''),
                'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                'raw_payload' => $order->raw_json ?? null,
                // Filled by temu:pull-tracking / temu2:pull-tracking (Temu OpenAPI).
                'tracking_number' => isset($order->tracking_number) ? trim((string) $order->tracking_number) ?: null : null,
                'tracking_company' => isset($order->carrier) ? trim((string) $order->carrier) ?: null : null,
                'show_id' => (int) $order->id,
            ],
            'tiktok', 'tiktok2' => (function () use ($order) {
                $raw = is_array($order->raw_json ?? null) ? $order->raw_json : [];
                $fromPayload = VeeqoShopifyFulfillmentService::trackingFromTikTokOrderPayload($raw);
                $tn = trim((string) ($fromPayload['tracking'] ?? ''));
                $carrier = trim((string) ($fromPayload['carrier'] ?? ''));
                if ($tn === '' && isset($order->tracking_number)) {
                    $tn = trim((string) $order->tracking_number);
                }
                if ($carrier === '') {
                    $carrier = trim((string) ($order->shipping_provider ?? ''));
                }

                return [
                    'status' => (string) ($order->order_status ?: $order->line_status ?: ''),
                    'order_date' => $order->order_created_at ?? null,
                    'updated_at' => $order->order_updated_at ?? $order->updated_at ?? null,
                    'sku' => (string) ($order->seller_sku ?: $order->sku_id ?: ''),
                    'catalog_sku' => (string) ($order->seller_sku ?: ''),
                    'display_title' => (string) ($order->product_name ?? ''),
                    'quantity' => max(1, (int) ($order->quantity ?? 1)),
                    'amount' => $this->firstPositiveAmount(
                        $order->order_amount ?? null,
                        isset($order->sale_price)
                            ? ((float) $order->sale_price) * max(1, (int) ($order->quantity ?? 1))
                            : null,
                        $order->original_price ?? null
                    ),
                    'order_id' => (string) ($order->order_id ?? ''),
                    'order_number' => (string) ($order->order_id ?? ''),
                    'import_status' => (string) ($order->import_status ?? ''),
                    'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                    'raw_payload' => $order->raw_json ?? null,
                    'tracking_number' => $tn !== '' ? $tn : null,
                    'tracking_company' => $carrier !== '' ? $carrier : null,
                    'show_id' => (int) $order->id,
                ];
            })(),
            'bestbuy', 'macy' => [
                'status' => (string) ($order->status ?? ''),
                'order_date' => $order->order_created_at ?? null,
                'updated_at' => $order->order_updated_at ?? $order->updated_at ?? null,
                'sku' => (string) ($order->sku ?? ''),
                'display_title' => (string) ($order->product_title ?? ''),
                'quantity' => (int) ($order->quantity ?? 1),
                'amount' => method_exists($order, 'lineAmount') ? $order->lineAmount() : null,
                'order_id' => (string) ($order->order_id ?? ''),
                'order_number' => (string) ($order->channel_order_id ?? $order->order_id ?? ''),
                'import_status' => (string) ($order->import_status ?? ''),
                'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                'raw_payload' => $order->raw_payload ?? null,
                'tracking_number' => null,
                'tracking_company' => isset($order->shipping_carrier)
                    ? (trim((string) $order->shipping_carrier) ?: null)
                    : null,
                'show_id' => (int) $order->id,
            ],
            'purchasingpower' => [
                'status' => (string) ($order->status ?? ''),
                'order_date' => $order->date_created ?? null,
                'updated_at' => $order->updated_at ?? null,
                'sku' => (string) ($order->offer_sku ?: $order->product_sku ?: ''),
                'display_title' => (string) ($order->product_name ?? ''),
                'quantity' => (int) ($order->quantity ?? 1),
                'amount' => $order->amount ?? null,
                'order_id' => (string) ($order->order_id ?? ''),
                'order_number' => (string) ($order->order_number ?? ''),
                'import_status' => (string) ($order->import_status ?? ''),
                'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                'raw_payload' => $order->raw_payload ?? null,
                'tracking_number' => isset($order->tracking_number) ? trim((string) $order->tracking_number) : null,
                'tracking_company' => isset($order->shipping_company) ? trim((string) $order->shipping_company) ?: null : null,
                'show_id' => (int) $order->id,
            ],
            'wayfair' => [
                'status' => (string) ($order->status ?? ''),
                'order_date' => $order->po_date ?? null,
                'updated_at' => $order->updated_at ?? null,
                'sku' => (string) ($order->sku ?? ''),
                'display_title' => (string) ($order->sku ?? ''),
                'quantity' => (int) ($order->quantity ?? 1),
                'amount' => $order->total_price ?? $order->unit_price ?? null,
                'order_id' => (string) ($order->po_number ?? ''),
                'order_number' => (string) ($order->po_number ?? ''),
                'import_status' => (string) ($order->import_status ?? ''),
                'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                'raw_payload' => $order->raw_payload ?? null,
                'tracking_number' => is_array($order->raw_payload ?? null)
                    ? (trim((string) ($order->raw_payload['tracking_number'] ?? '')) ?: null)
                    : (trim((string) ($order->list_tracking_number ?? '')) ?: null),
                'tracking_company' => is_array($order->raw_payload ?? null)
                    ? (trim((string) ($order->raw_payload['tracking_company'] ?? '')) ?: null)
                    : (trim((string) ($order->list_tracking_company ?? '')) ?: null),
                'show_id' => (int) $order->id,
            ],
            'doba' => [
                'status' => (string) ($order->order_status ?? ''),
                'order_date' => $order->order_time ?? null,
                'updated_at' => $order->updated_at ?? null,
                'sku' => (string) ($order->sku ?? ''),
                'display_title' => (string) ($order->product_name ?? ''),
                'quantity' => (int) ($order->quantity ?? 1),
                'amount' => $order->total_price ?? $order->item_price ?? null,
                'order_id' => (string) ($order->order_no ?? ''),
                'order_number' => (string) ($order->platform_order_no ?: $order->order_no ?: ''),
                'import_status' => (string) ($order->import_status ?? ''),
                'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                'raw_payload' => $order->order_json ?? $order->raw_payload ?? null,
                'tracking_number' => ($dobaTrack = $this->dobaTrackingFromStoredOrder($order))['tracking'] ?: null,
                'tracking_company' => $dobaTrack['carrier'] !== '' ? $dobaTrack['carrier'] : null,
                'show_id' => (int) $order->id,
            ],
            default => (function () use ($order) {
                $tn = null;
                foreach (['tracking_number', 'trackingNumber', 'list_tracking_number'] as $field) {
                    if (! isset($order->{$field})) {
                        continue;
                    }
                    $candidate = trim((string) $order->{$field});
                    if ($candidate === '' || strtolower($candidate) === 'null') {
                        continue;
                    }
                    $tn = $candidate;
                    break;
                }
                $carrier = null;
                foreach (['tracking_company', 'carrier', 'carrier_name', 'shipping_company', 'list_tracking_company'] as $field) {
                    if (! isset($order->{$field})) {
                        continue;
                    }
                    $candidate = trim((string) $order->{$field});
                    if ($candidate === '' || strtolower($candidate) === 'null') {
                        continue;
                    }
                    $carrier = $candidate;
                    break;
                }

                return [
                    'status' => (string) ($order->status ?? ''),
                    'order_date' => $order->order_date ?? null,
                    'updated_at' => $order->updated_at ?? null,
                    'sku' => (string) ($order->sku ?? ''),
                    'display_title' => (string) ($order->display_title ?? ''),
                    'quantity' => (int) ($order->quantity ?? 1),
                    'amount' => $order->amount ?? null,
                    'order_id' => (string) ($order->order_id ?? ''),
                    'order_number' => (string) ($order->order_number ?? ''),
                    'import_status' => (string) ($order->import_status ?? ''),
                    'shopify_order_id' => (string) ($order->shopify_order_id ?? ''),
                    'raw_payload' => $order->raw_payload ?? null,
                    'tracking_number' => $tn,
                    'tracking_company' => $carrier,
                    'show_id' => (int) $order->id,
                ];
            })(),
        };
    }

    /**
     * Use the stored amount when it is &gt; 0; otherwise recover the original
     * sale from line items / payload. Cancelled and refunded orders often store 0.
     */
    protected function resolveNormalizedAmount(string $slug, object $order, mixed $primary): ?float
    {
        $picked = $this->firstPositiveAmount($primary);
        if ($picked !== null) {
            return $picked;
        }

        return match ($slug) {
            'amazon' => $this->amazonEffectiveAmount($order),
            'temu', 'temu2' => $this->firstPositiveAmount(
                $order->order_base_amount ?? null,
                $order->order_total_amount ?? null,
                TemuOrderAmountParser::amountFromOrder($order),
                $this->amountFromPayload($order->amount_raw_json ?? null),
                $this->amountFromPayload($order->raw_json ?? null)
            ),
            'tiktok', 'tiktok2' => $this->firstPositiveAmount(
                $order->order_amount ?? null,
                isset($order->sale_price)
                    ? ((float) $order->sale_price) * max(1, (int) ($order->quantity ?? 1))
                    : null,
                $order->original_price ?? null,
                $this->amountFromPayload($order->raw_json ?? null)
            ),
            'bestbuy', 'macy' => $this->firstPositiveAmount(
                method_exists($order, 'lineAmount') ? $order->lineAmount() : null,
                $order->unit_price ?? null,
                isset($order->unit_price)
                    ? ((float) $order->unit_price) * max(1, (int) ($order->quantity ?? 1))
                    : null
            ),
            'wayfair' => $this->firstPositiveAmount(
                $order->total_price ?? null,
                isset($order->unit_price)
                    ? ((float) $order->unit_price) * max(1, (int) ($order->quantity ?? 1))
                    : null
            ),
            'doba' => $this->firstPositiveAmount(
                $order->total_price ?? null,
                $order->item_price ?? null,
                isset($order->item_price)
                    ? ((float) $order->item_price) * max(1, (int) ($order->quantity ?? 1))
                    : null
            ),
            default => $this->firstPositiveAmount(
                $order->amount ?? null,
                $order->total_amount ?? null,
                $order->total_price ?? null,
                $order->order_total_amount ?? null,
                $order->order_amount ?? null,
                $order->item_price ?? null,
                isset($order->sale_price)
                    ? ((float) $order->sale_price) * max(1, (int) ($order->quantity ?? 1))
                    : null,
                isset($order->unit_price)
                    ? ((float) $order->unit_price) * max(1, (int) ($order->quantity ?? 1))
                    : null,
                $this->amountFromPayload($order->raw_payload ?? $order->raw_json ?? null)
            ),
        };
    }

    protected function amazonEffectiveAmount(object $order): ?float
    {
        $fromItems = 0.0;
        if (method_exists($order, 'relationLoaded') && $order->relationLoaded('items')) {
            foreach ($order->items as $item) {
                $fromItems += (float) ($item->price ?? 0);
            }
        }

        $raw = AmazonOrder::decodeRawPayload($order->raw_data ?? null);
        $fromJson = $this->firstPositiveAmount(
            data_get($raw, 'OrderTotal.Amount'),
            data_get($raw, 'orderTotal.amount'),
            data_get($raw, 'OrderTotal.amount')
        );

        return $this->firstPositiveAmount(
            $order->total_amount ?? null,
            $fromItems > 0 ? $fromItems : null,
            $fromJson
        );
    }

    protected function firstPositiveAmount(mixed ...$values): ?float
    {
        foreach ($values as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_string($value)) {
                $value = str_replace([',', '$', ' '], '', trim($value));
            }
            if (! is_numeric($value)) {
                continue;
            }
            $n = round((float) $value, 2);
            if ($n > 0) {
                return $n;
            }
        }

        return null;
    }

    protected function amountFromPayload(mixed $payload): ?float
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($payload)) {
            return null;
        }

        $direct = $this->firstPositiveAmount(
            $payload['amount'] ?? null,
            $payload['total'] ?? null,
            $payload['total_amount'] ?? null,
            $payload['order_total'] ?? null,
            $payload['order_total_amount'] ?? null,
            $payload['order_base_amount'] ?? null,
            $payload['grand_total'] ?? null,
            $payload['item_price'] ?? null,
            $payload['itemPrice'] ?? null,
            $payload['sale_price'] ?? null,
            $payload['order_amount'] ?? null,
            $payload['goodsAmount'] ?? null,
            $payload['baseAmount'] ?? null,
            data_get($payload, 'OrderTotal.Amount'),
            data_get($payload, 'orderTotal.amount'),
            data_get($payload, 'pricingSummary.total'),
            data_get($payload, 'pricingSummary.priceSubtotal'),
            data_get($payload, 'paymentSummary.total'),
            data_get($payload, 'lineItemCost.value'),
            data_get($payload, 'totalFee.amount'),
            TemuOrderAmountParser::pickMoney($payload['parentOrderMap'] ?? [], ['basePriceTotal', 'retailPriceTotal', 'estimatedRevenue', 'customerPaid'])
        );
        if ($direct !== null) {
            return $direct;
        }

        $lines = $payload['lineItems'] ?? $payload['line_items'] ?? $payload['items'] ?? null;
        if (! is_array($lines)) {
            return null;
        }
        $sum = 0.0;
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $lineAmt = $this->firstPositiveAmount(
                data_get($line, 'lineItemCost.value'),
                $line['amount'] ?? null,
                $line['total'] ?? null,
                $line['item_price'] ?? null,
                $line['price'] ?? null
            );
            if ($lineAmt !== null) {
                $sum += $lineAmt;
            }
        }

        return $sum > 0 ? round($sum, 2) : null;
    }

    /**
     * Map lowercased channel_master name → enabled Marketplace Manager registry channel.
     * Same matching used on /marketplace.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function managerChannelsByMpKey(): array
    {
        $map = [];
        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            if (! ($channel['enabled'] ?? false)) {
                continue;
            }
            foreach (($channel['mp_channel_keys'] ?? []) as $candidate) {
                $key = strtolower(trim((string) $candidate));
                if ($key === '' || isset($map[$key])) {
                    continue;
                }
                $map[$key] = $channel;
            }
        }

        return $map;
    }

    /**
     * Channel GROI% / GPFT% from channel_master_calculated_data, keyed by MM slug.
     *
     * @return array<string, array{groi_pct: ?float, gpft_pct: ?float}>
     */
    protected function channelProfitPctBySlug(): array
    {
        $out = [];
        if (! Schema::hasTable('channel_master_calculated_data')) {
            return $out;
        }

        $byChannel = [];
        try {
            foreach (ChannelMasterCalculatedData::query()->get(['channel', 'g_roi', 'gprofit_pct']) as $row) {
                $key = strtolower(trim((string) ($row->channel ?? '')));
                if ($key === '' || array_key_exists($key, $byChannel)) {
                    continue;
                }
                $byChannel[$key] = [
                    'groi_pct' => is_numeric($row->g_roi) ? round((float) $row->g_roi, 2) : null,
                    'gpft_pct' => is_numeric($row->gprofit_pct) ? round((float) $row->gprofit_pct, 2) : null,
                ];
            }
        } catch (\Throwable) {
            return $out;
        }

        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            if (! ($channel['enabled'] ?? false)) {
                continue;
            }
            $slug = (string) ($channel['slug'] ?? '');
            if ($slug === '') {
                continue;
            }

            $metrics = ['groi_pct' => null, 'gpft_pct' => null];
            foreach (($channel['mp_channel_keys'] ?? []) as $candidate) {
                $key = strtolower(trim((string) $candidate));
                if ($key !== '' && array_key_exists($key, $byChannel)) {
                    $metrics = $byChannel[$key];
                    break;
                }
            }
            $out[$slug] = $metrics;
        }

        return $out;
    }

    /**
     * When a channel has no saved Ch Orders URL, store the in-app marketplace orders page.
     */
    protected function autoFillMissingChOrdersLinks(): void
    {
        if (! Schema::hasTable('channel_master') || ! Schema::hasColumn('channel_master', 'ch_orders_link')) {
            return;
        }

        try {
            $managerByMpKey = $this->managerChannelsByMpKey();
            $rows = ChannelMaster::query()
                ->where(function ($q) {
                    $q->whereNull('ch_orders_link')->orWhere('ch_orders_link', '');
                })
                ->get(['id', 'channel']);

            foreach ($rows as $row) {
                $manager = $managerByMpKey[strtolower(trim((string) $row->channel))] ?? null;
                $slug = $manager['slug'] ?? null;
                if (! is_string($slug) || $slug === '') {
                    continue;
                }
                ChannelMaster::query()->where('id', $row->id)->update([
                    'ch_orders_link' => route('marketplace.orders', $slug),
                ]);
            }
        } catch (\Throwable) {
            // Display still falls back to orders_url / order_url.
        }
    }

    /**
     * Resolve channel_master id + Ch Orders link for each Marketplace Manager slug.
     *
     * @return array<string, array{channel_id: ?int, ch_orders_link: ?string}>
     */
    protected function channelMasterMetaBySlug(): array
    {
        $out = [];
        if (! Schema::hasTable('channel_master')) {
            return $out;
        }

        $this->autoFillMissingChOrdersLinks();
        $hasChOrdersLink = Schema::hasColumn('channel_master', 'ch_orders_link');
        $select = ['id', 'channel'];
        if ($hasChOrdersLink) {
            $select[] = 'ch_orders_link';
        }

        $byName = [];
        foreach (ChannelMaster::query()->get($select) as $row) {
            $key = strtolower(trim((string) $row->channel));
            if ($key === '' || isset($byName[$key])) {
                continue;
            }
            $link = $hasChOrdersLink ? trim((string) ($row->ch_orders_link ?? '')) : '';
            $byName[$key] = [
                'channel_id' => (int) $row->id,
                'ch_orders_link' => $link !== '' ? $link : null,
            ];
        }

        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            if (! ($channel['enabled'] ?? false)) {
                continue;
            }
            $slug = (string) ($channel['slug'] ?? '');
            if ($slug === '') {
                continue;
            }

            $meta = ['channel_id' => null, 'ch_orders_link' => null];
            foreach (($channel['mp_channel_keys'] ?? []) as $candidate) {
                $key = strtolower(trim((string) $candidate));
                if ($key !== '' && isset($byName[$key])) {
                    $meta = $byName[$key];
                    break;
                }
            }
            if (empty($meta['ch_orders_link'])) {
                $meta['ch_orders_link'] = route('marketplace.orders', $slug);
            }
            $out[$slug] = $meta;
        }

        return $out;
    }

    /**
     * Summary-bar metrics (same keys shown on the SOF page badges).
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|null  $channelRows
     * @return array<string, int|string>
     */
    public function collectSummaryTotals(?int $channelCount = null, $channelRows = null): array
    {
        if ($channelCount === null) {
            $channelCount = Schema::hasTable('channel_master')
                ? (int) ChannelMaster::query()
                    ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                    ->whereNotNull('channel')
                    ->where('channel', '!=', '')
                    ->count()
                : 0;
        }

        $pendingTotal = 0;
        if ($channelRows !== null) {
            $pendingTotal = (int) collect($channelRows)->sum(function ($row) {
                return ($row['pending_count'] ?? null) !== null ? (int) $row['pending_count'] : 0;
            });
        } else {
            $pendingTotal = (int) array_sum($this->pendingOrderCountsBySlug());
        }

        $scanDone = $this->scanDoneLast24HoursCount();
        $inReceived = $this->inReceivedOrdersCount();

        return [
            'channel_count' => (int) $channelCount,
            'pending_total' => $pendingTotal,
            'fulfilled_24h' => $this->fulfilledLast24HoursCount(),
            'label_created_no_tracking' => count($this->labelCreatedNoTrackingRows()),
            'scan_done_24h' => $scanDone,
            'in_transit_total' => $this->inTransitOrdersCount(),
            'in_received_total' => $inReceived,
            'received_by_carrier_total' => $scanDone + $inReceived,
            'invoiced_total' => $this->invoicedOrdersCount(),
            'delivered_total' => $this->deliveredOrdersCount(),
            'all_order_total' => $this->allOrdersCount(),
            'calculated_at' => now($this->sofTimezone())->toDateTimeString(),
        ];
    }

    /**
     * Upsert one Eastern-day history row (used by sof:snapshot-daily at 00:00 EST/EDT).
     * Always writes a row for that date — even when every metric is unchanged vs the prior day.
     *
     * @param  bool  $onlyIfMissing  When true, skip update if the day already has a row (catch-up safe).
     */
    public function saveDailySnapshot(?string $snapshotDate = null, bool $onlyIfMissing = false): SalesOrderFulfillmentDailySummary
    {
        if (! Schema::hasTable('sales_order_fulfillment_daily_data')) {
            throw new \RuntimeException('sales_order_fulfillment_daily_data table missing — run migrations.');
        }

        $date = $snapshotDate ?: now($this->sofTimezone())->subDay()->toDateString();

        $existing = SalesOrderFulfillmentDailySummary::query()
            ->whereDate('snapshot_date', $date)
            ->first();

        if ($onlyIfMissing && $existing) {
            return $existing;
        }

        $summary = $this->collectSummaryTotals();
        // Stamp every write so identical counts still produce a fresh daily record.
        $summary['recorded_at'] = now($this->sofTimezone())->toIso8601String();
        $summary['unchanged_ok'] = true;

        $prev = SalesOrderFulfillmentDailySummary::query()
            ->whereDate('snapshot_date', '<', $date)
            ->orderByDesc('snapshot_date')
            ->first();
        $prevData = $prev?->summary_data ?? [];
        $metricKeys = array_keys(self::historyMetricKeys());
        $sameAsPrev = $prev !== null;
        foreach ($metricKeys as $key) {
            if ((int) ($summary[$key] ?? 0) !== (int) ($prevData[$key] ?? -1)) {
                $sameAsPrev = false;
                break;
            }
        }
        $summary['same_as_previous_day'] = $sameAsPrev;

        $row = $existing ?? new SalesOrderFulfillmentDailySummary(['snapshot_date' => $date]);
        $row->snapshot_date = $date;
        $row->summary_data = $summary;
        $row->notes = $sameAsPrev
            ? 'Daily SOF snapshot (no metric change vs prior day — still recorded)'
            : 'Daily SOF snapshot (Eastern day)';
        $row->updated_at = now();
        $row->save();

        return $row->fresh();
    }

    /**
     * Read a history metric from a daily summary_data blob.
     * Received by carrier = stored combined total, else Shipped/Received + In Received.
     */
    protected function historyMetricValue(array $sd, string $metric): ?float
    {
        if ($metric === 'received_by_carrier_total') {
            if (array_key_exists('received_by_carrier_total', $sd)) {
                return (float) $sd['received_by_carrier_total'];
            }
            if (array_key_exists('scan_done_24h', $sd) || array_key_exists('in_received_total', $sd)) {
                return (float) ($sd['scan_done_24h'] ?? 0) + (float) ($sd['in_received_total'] ?? 0);
            }

            return null;
        }

        if (! array_key_exists($metric, $sd)) {
            return null;
        }

        return (float) $sd[$metric];
    }

    /** Metric keys used by history dots / charts (badge → summary_data key). */
    public static function historyMetricKeys(): array
    {
        return [
            'channel_count' => 'Channels',
            'pending_total' => 'Pending',
            'fulfilled_24h' => 'Label Created / No Scan',
            'label_created_no_tracking' => 'Label Created / No Tracking',
            'received_by_carrier_total' => 'Recd/Transit',
            'in_transit_total' => 'Recd/Transit',
            'invoiced_total' => 'Invoiced',
            'delivered_total' => 'Delivered',
            'all_order_total' => 'All Order',
        ];
    }

    /**
     * Trend dots for summary badges — same idea as Active Channel Master.
     * Returns [older, newer] per metric for green/red/gray coloring.
     */
    public function historyDotTrends(): JsonResponse
    {
        try {
            if (! Schema::hasTable('sales_order_fulfillment_daily_data')) {
                return response()->json(['success' => true, 'metrics' => (object) []]);
            }

            $rows = SalesOrderFulfillmentDailySummary::query()
                ->orderBy('snapshot_date', 'desc')
                ->take(30)
                ->get();

            $metrics = [];
            foreach (array_keys(self::historyMetricKeys()) as $key) {
                $metrics[$key] = [null, null];
            }

            // Compare latest day vs the immediately previous recorded day (even if values match → gray).
            if ($rows->count() >= 2) {
                $newer = $rows->get(0)->summary_data ?? [];
                $older = $rows->get(1)->summary_data ?? [];
                foreach (array_keys(self::historyMetricKeys()) as $key) {
                    $metrics[$key] = [
                        $this->historyMetricValue($older, $key),
                        $this->historyMetricValue($newer, $key),
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'metrics' => $metrics,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'metrics' => (object) [],
            ], 500);
        }
    }

    /**
     * Chart.js series for one summary metric (Active Channel Master style).
     */
    public function historyChartData(Request $request): JsonResponse
    {
        try {
            $metric = trim((string) $request->input('metric', 'pending_total'));
            $days = (int) $request->input('days', 30);
            $labels = self::historyMetricKeys();
            if (! array_key_exists($metric, $labels)) {
                return response()->json(['success' => false, 'message' => 'Unknown metric'], 400);
            }

            $tz = $this->sofTimezone();
            $end = now($tz)->startOfDay();
            $byDate = [];
            if (Schema::hasTable('sales_order_fulfillment_daily_data')) {
            $query = SalesOrderFulfillmentDailySummary::query()->orderBy('snapshot_date', 'asc');
            if ($days > 0) {
                    $query->where('snapshot_date', '>=', $end->copy()->subDays(max(0, $days - 1))->toDateString());
                }
                foreach ($query->get() as $row) {
                    $value = $this->historyMetricValue($row->summary_data ?? [], $metric);
                    if ($value === null) {
                        continue;
                    }
                    $key = Carbon::parse($row->snapshot_date)->timezone($tz)->toDateString();
                    $byDate[$key] = $value;
                }
            }

            $start = $days > 0
                ? $end->copy()->subDays(max(0, $days - 1))
                : (! empty($byDate)
                    ? Carbon::parse(array_key_first($byDate), $tz)->startOfDay()
                    : $end->copy());

            $chartData = [];
            $last = null;
            for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
                $key = $cursor->toDateString();
                if (array_key_exists($key, $byDate)) {
                    $last = $byDate[$key];
                }
                if ($last === null) {
                    continue;
                }
                $chartData[] = [
                    'date' => $cursor->format('M d'),
                    'value' => $last,
                    'snapshot_date' => $key,
                ];
            }

            $badgeValue = $request->input('badge_value');
            if ($badgeValue !== null && $badgeValue !== '' && is_numeric($badgeValue)) {
                $live = (float) $badgeValue;
                if ($chartData === []) {
                    $chartData[] = [
                        'date' => $end->format('M d'),
                        'value' => $live,
                        'snapshot_date' => $end->toDateString(),
                    ];
                } else {
                    $lastIdx = array_key_last($chartData);
                    $chartData[$lastIdx]['value'] = $live;
                    $chartData[$lastIdx]['date'] = $end->format('M d');
                    $chartData[$lastIdx]['snapshot_date'] = $end->toDateString();
                }
            }

            return response()->json([
                'success' => true,
                'label' => $labels[$metric],
                'metric' => $metric,
                'data' => $chartData,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => [],
            ], 500);
        }
    }

    /**
     * Manual carrier + shipment status for one tracking number.
     */
    public function saveRowCarrierStatus(Request $request): JsonResponse
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return response()->json(['success' => false, 'message' => 'Carrier status storage is not available.'], 422);
        }

        $tracking = trim((string) $request->input('tracking_number', ''));
        $carrier = trim((string) $request->input('carrier', ''));
        $status = trim((string) $request->input('shipment_status', ''));
        $normalized = strtoupper((string) preg_replace('/\s+/', '', $tracking));
        if ($normalized === '' || ! $this->looksLikeCarrierTrackingNumber($normalized)) {
            return response()->json([
                'success' => false,
                'message' => 'This row has no tracking number to update.',
            ], 422);
        }

        $allowedStatuses = [
            ShipmentTrackingService::STATUS_PENDING,
            ShipmentTrackingService::STATUS_INFO_RECEIVED,
            ShipmentTrackingService::STATUS_IN_TRANSIT,
            ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
            ShipmentTrackingService::STATUS_PICKUP,
            ShipmentTrackingService::STATUS_DELIVERED,
            ShipmentTrackingService::STATUS_EXCEPTION,
            ShipmentTrackingService::STATUS_FAILED,
            ShipmentTrackingService::STATUS_EXPIRED,
            ShipmentTrackingService::STATUS_NOT_FOUND,
        ];
        if (! in_array($status, $allowedStatuses, true)) {
            return response()->json(['success' => false, 'message' => 'Choose a status.'], 422);
        }

        $allowedCarriers = ['USPS', 'UPS', 'FedEx', 'DHL', 'GOFO', 'OnTrac', 'Amazon', 'LaserShip', 'Other'];
        if ($carrier === '' || (mb_strlen($carrier) > 64)) {
            return response()->json(['success' => false, 'message' => 'Choose a carrier.'], 422);
        }
        if (! in_array($carrier, $allowedCarriers, true)) {
            $carrier = mb_substr($carrier, 0, 64);
        }

        $now = now();
        $existing = DB::table('carrier_tracking_statuses')
            ->where('tracking_number', $tracking)
            ->orWhere('tracking_number', $normalized)
            ->first();
        $storedNumber = ($existing && trim((string) ($existing->tracking_number ?? '')) !== '')
            ? (string) $existing->tracking_number
            : $normalized;

        DB::table('carrier_tracking_statuses')->updateOrInsert(
            ['tracking_number' => $storedNumber],
            [
                'carrier' => $carrier,
                'shipment_status' => $status,
                'shipment_checked_at' => $now,
                'updated_at' => $now,
                'created_at' => $existing->created_at ?? $now,
            ]
        );

        if (Schema::hasTable('shopify_raw_orders')) {
            try {
                DB::table('shopify_raw_orders')
                    ->where('tracking_number', $storedNumber)
                    ->orWhere('tracking_number', $tracking)
                    ->orWhere('tracking_number', $normalized)
                    ->update([
                        'tracking_company' => $carrier,
                        'shipment_status' => $status,
                        'shipment_checked_at' => $now,
                        'updated_at' => $now,
                    ]);
            } catch (\Throwable) {
                // The carrier status table is what Sales Order Fulfillment reads first.
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Carrier and status saved.',
            'tracking_company' => $carrier,
            'shipment_status' => $status,
            'status_label' => $this->carrierShipmentStatusLabel($status) ?? $status,
        ]);
    }

    /**
     * Add or replace the tracking number on one Sales Order Fulfillment row.
     */
    public function saveRowTrackingNumber(Request $request): JsonResponse
    {
        $tracking = strtoupper((string) preg_replace('/\s+/', '', trim((string) $request->input('tracking_number', ''))));
        if ($tracking === '' || ! $this->looksLikeCarrierTrackingNumber($tracking)) {
            return response()->json([
                'success' => false,
                'message' => 'Enter a carrier tracking number.',
            ], 422);
        }

        $slug = strtolower(trim((string) $request->input('mm_slug', '')));
        $showId = (int) $request->input('show_id', 0);
        if ($showId <= 0) {
            $showId = (int) $request->input('row_id', 0);
        }
        if ($slug === '' || $showId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'This order cannot be updated.',
            ], 422);
        }

        $carrier = TrackingCarrierGuesser::fill(null, $tracking) ?? '';
        $sofRow = [
            'shopify_order_id' => trim((string) $request->input('shopify_order_id', '')),
            'order_number' => trim((string) $request->input('order_number', '')),
            'order_id' => trim((string) $request->input('order_id', '')),
            'order_id_api' => trim((string) $request->input('order_id_api', '')),
        ];
        $this->persistPulledChannelTracking($slug, $showId, $sofRow, $tracking, $carrier);

        return response()->json([
            'success' => true,
            'message' => 'Tracking number saved.',
            'tracking_number' => $tracking,
            'tracking_company' => $carrier,
        ]);
    }

    /**
     * Partial bulk update of shipment fields on shopify_raw_orders.
     * Only keys present in `fields` are written (dirty-field patch).
     */
    public function bulkUpdateShipment(Request $request): JsonResponse
    {
        if (! Schema::hasTable('shopify_raw_orders')) {
            return response()->json(['success' => false, 'message' => 'shopify_raw_orders table missing.'], 422);
        }

        $validated = $request->validate([
            'rows' => 'required|array|min:1|max:200',
            'rows.*.shopify_order_id' => 'nullable|string|max:64',
            'rows.*.order_number' => 'nullable|string|max:128',
            'rows.*.order_id' => 'nullable|string|max:128',
            'rows.*.order_id_api' => 'nullable|string|max:128',
            'rows.*.tracking_number' => 'nullable|string|max:128',
            'fields' => 'required|array|min:1',
        ]);

        $allowed = [
            'tracking_number',
            'tracking_company',
            'tracking_url',
            'shipment_status',
            'shipment_status_detail',
        ];

        $fields = [];
        foreach ($allowed as $key) {
            if (! array_key_exists($key, $validated['fields'])) {
                continue;
            }
            $val = $validated['fields'][$key];
            if ($val === null) {
                $fields[$key] = null;
                continue;
            }
            $fields[$key] = is_string($val) ? trim($val) : $val;
        }

        if ($fields === []) {
            return response()->json([
                'success' => false,
                'message' => 'No editable fields provided. Only changed fields are saved.',
            ], 422);
        }

        if (array_key_exists('shipment_status', $fields) && $fields['shipment_status'] !== null && $fields['shipment_status'] !== '') {
            $allowedStatuses = [
                ShipmentTrackingService::STATUS_PENDING,
                ShipmentTrackingService::STATUS_INFO_RECEIVED,
                ShipmentTrackingService::STATUS_IN_TRANSIT,
                ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
                ShipmentTrackingService::STATUS_PICKUP,
                ShipmentTrackingService::STATUS_DELIVERED,
                ShipmentTrackingService::STATUS_EXCEPTION,
                ShipmentTrackingService::STATUS_FAILED,
                ShipmentTrackingService::STATUS_EXPIRED,
                ShipmentTrackingService::STATUS_NOT_FOUND,
            ];
            if (! in_array((string) $fields['shipment_status'], $allowedStatuses, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid shipment_status value.',
                ], 422);
            }
        }

        $updated = 0;
        $skipped = 0;
        $errors = [];
        $now = now();

        foreach ($validated['rows'] as $idx => $row) {
            try {
                $query = DB::table('shopify_raw_orders');
                $matched = false;

                $sid = trim((string) ($row['shopify_order_id'] ?? ''));
                if ($sid !== '' && ctype_digit($sid)) {
                    $query->where('order_id', (int) $sid);
                    $matched = true;
                } else {
                    $candidates = [];
                    foreach (['order_number', 'order_id', 'order_id_api'] as $k) {
                        $v = trim((string) ($row[$k] ?? ''));
                        if ($v !== '') {
                            $candidates[] = $v;
                            if (! str_starts_with($v, 'Amz')) {
                                $candidates[] = 'Amz'.$v;
                            }
                        }
                    }
                    $candidates = array_values(array_unique($candidates));
                    if ($candidates !== []) {
                        $query->whereIn('order_number', $candidates);
                        $matched = true;
                    } else {
                        $tn = trim((string) ($row['tracking_number'] ?? ''));
                        if ($tn !== '') {
                            $query->where('tracking_number', $tn);
                            $matched = true;
                        }
                    }
                }

                if (! $matched) {
                    $skipped++;
                    $errors[] = 'Row '.($idx + 1).': no Shopify match key.';
                    continue;
                }

                $payload = array_merge($fields, [
                    'shipment_checked_at' => $now,
                    'updated_at' => $now,
                ]);

                $affected = $query->update($payload);
                if ($affected > 0) {
                    $updated += $affected;
                } else {
                    $skipped++;
                    $errors[] = 'Row '.($idx + 1).': no matching shopify_raw_orders row.';
                }
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = 'Row '.($idx + 1).': '.$e->getMessage();
            }
        }

        return response()->json([
            'success' => $updated > 0,
            'message' => $updated > 0
                ? "Updated {$updated} Shopify order row(s)."
                    .($skipped > 0 ? " Skipped {$skipped}." : '')
                : 'No rows updated.'.($errors !== [] ? ' '.implode(' ', array_slice($errors, 0, 3)) : ''),
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 10),
            'fields' => array_keys($fields),
        ], $updated > 0 ? 200 : 422);
    }

    /**
     * GOFO Open API connectivity / auth check for Sales Order Fulfillment tools.
     */
    public function gofoStatus(GofoExpressService $gofo): JsonResponse
    {
        if (! $gofo->isConfigured()) {
            return response()->json([
                'success' => false,
                'configured' => false,
                'message' => 'GOFO credentials missing. Set GOFO_USERNAME / GOFO_PASSWORD / GOFO_API_BASE in .env.',
            ], 422);
        }

        $ping = $gofo->ping();

        return response()->json([
            'success' => (bool) ($ping['ok'] ?? false),
            'configured' => true,
            'api_base' => (string) config('services.gofo.api_base', ''),
            'code' => $ping['code'] ?? null,
            'message' => $ping['msg'] ?? '',
            'data' => $ping['data'] ?? null,
        ], ($ping['ok'] ?? false) ? 200 : 502);
    }

    /**
     * Verify whether a consignee ZIP is in GOFO delivery range.
     */
    public function gofoVerifyDelivery(Request $request, GofoExpressService $gofo): JsonResponse
    {
        if (! $gofo->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'GOFO not configured.'], 422);
        }

        $validated = $request->validate([
            'consigneeCountry' => 'required|string|max:40',
            'consigneeCode' => 'required|string|max:20',
            'consigneeState' => 'nullable|string|max:80',
            'consigneeCity' => 'nullable|string|max:80',
            'consigneeArea' => 'nullable|string|max:80',
            'consigneeStreet' => 'nullable|string|max:200',
        ]);

        $res = $gofo->verifyDelivery($validated);

        return response()->json([
            'success' => (bool) ($res['ok'] ?? false),
            'code' => $res['code'] ?? null,
            'message' => $res['msgEn'] ?? $res['msg'] ?? '',
            'data' => $res['data'] ?? null,
        ], ($res['ok'] ?? false) ? 200 : 200);
    }

    /**
     * Track a GOFO waybill / customer order number.
     */
    public function gofoTrack(Request $request, GofoExpressService $gofo): JsonResponse
    {
        if (! $gofo->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'GOFO not configured.'], 422);
        }

        $validated = $request->validate([
            'orderNo' => 'required|string|max:80',
        ]);

        $res = $gofo->track($validated['orderNo']);
        $events = is_array($res['data'] ?? null) ? $res['data'] : [];
        $latest = is_array($events) && array_is_list($events) ? ($events[0] ?? []) : (is_array($events) ? $events : []);
        $status = null;
        if (is_array($latest) && $latest !== []) {
            $status = $gofo->normalizeTrackStatus(
                (string) ($latest['operationMove'] ?? ''),
                (string) ($latest['enContext'] ?? $latest['pubEsContext'] ?? '')
            );
        }

        return response()->json([
            'success' => (bool) ($res['ok'] ?? false),
            'code' => $res['code'] ?? null,
            'message' => $res['msgEn'] ?? $res['msg'] ?? '',
            'status' => $status,
            'data' => $events,
        ]);
    }

    /**
     * Refresh shipment status for open GOFO-tracked orders via native GOFO API.
     */
    public function gofoRefreshStatuses(Request $request, ShipmentTrackingService $tracking): JsonResponse
    {
        if (! $tracking->hasGofo()) {
            return response()->json([
                'success' => false,
                'message' => 'GOFO not configured.',
            ], 422);
        }

        $limit = max(1, min(80, (int) $request->input('limit', 40)));

        try {
            $params = [
                '--only-open' => true,
                '--stale' => 0,
                '--limit' => $limit,
                '--carrier' => 'GOFO',
            ];

            $exit = Artisan::call('tracking:sync-status', $params);
            $output = trim(Artisan::output());

            return response()->json([
                'success' => $exit === 0,
                'message' => $exit === 0
                    ? "GOFO shipment statuses refreshed (up to {$limit} open packages)."
                    : 'GOFO status refresh finished with errors.',
                'output' => $output,
            ], $exit === 0 ? 200 : 500);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to refresh GOFO statuses: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * SKU × site GROI / GPFT / NROI / NPFT — same formulas as marketplace Analytics.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachSkuSiteProfitPctToRows(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        $ctxBySlug = $this->siteProfitContextBySlug();
        $priceBySlugNorm = $this->listingPriceBySlugAndNorm($rows);

        // Doba "pickup with a prepaid label" orders are priced at Doba's self-pick price (no ship), exactly like
        // /doba-tabulator-withoutship. Everything else uses the with-ship price above.
        $dobaSelfPick = [];
        $dobaSkus = [];
        foreach ($rows as $r) {
            if (($r['mm_slug'] ?? '') === 'doba' && ($r['ship_rule'] ?? null) === 'prepaid') {
                foreach ($this->rowLookupSkus($r) as $s) {
                    $dobaSkus[$s] = true;
                }
            }
        }
        if ($dobaSkus !== []) {
            $dobaSelfPick = $this->priceMapFromTable('doba_metrics', 'sku', 'self_pick_price', array_keys($dobaSkus));
        }

        foreach ($rows as &$row) {
            $slug = (string) ($row['mm_slug'] ?? '');
            $ctx = $ctxBySlug[$slug] ?? [
                'margin' => 0.80,
                'ads' => 0.0,
                'ship_key' => 'ship',
                'is_temu' => false,
                'is_temu2' => false,
                'no_ads' => false,
            ];
            $listing = 0.0;
            foreach ($this->rowLookupSkus($row) as $lookupSku) {
                $norm = ShopifySku::normalizeSkuForShopifyLookup($lookupSku);
                if ($slug === 'doba' && ($row['ship_rule'] ?? null) === 'prepaid' && $norm !== '' && isset($dobaSelfPick[$norm])) {
                    $listing = (float) $dobaSelfPick[$norm];
                    break;
                }
                if ($norm !== '' && isset($priceBySlugNorm[$slug][$norm])) {
                    $listing = (float) $priceBySlugNorm[$slug][$norm];
                    break;
                }
            }
            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $amount = is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0.0;
            if ($amount <= 0 && $listing > 0) {
                $amount = round($listing * $qty, 2);
                $row['amount'] = $amount;
            }
            $orderUnit = $amount > 0 ? round($amount / $qty, 2) : 0.0;
            // Doba: the buyer's order amount already carries the shipping income, and the full product ship is
            // subtracted as cost, so profit must be taken on what was really paid. The listing price (item part
            // only, e.g. $1.98 of a $6.06 order) gave -281% NROI instead of ~96%.
            // Purchasing Power: an order's profit is taken on what one unit really sold for. The first
            // purchasing_power_products row of a SKU can be an old / duplicate offer price (e.g. $49.49 for an order
            // paid $53.99), which showed 8% GPFT / 20% GROI where the order's own price gives 13% / 35%.
            $price = in_array($slug, ['doba', 'wayfair', 'purchasingpower'], true)
                ? ($orderUnit > 0 ? $orderUnit : $listing)
                : ($listing > 0 ? $listing : $orderUnit);
            // Amazon: the order's profit is taken on what one unit really sold for (ItemPrice, no sales tax), not on the
            // datasheet price, which can lag behind a price change (e.g. sold at $15.99, datasheet still lower).
            if ($slug === 'amazon' && is_numeric($row['unit_price_paid'] ?? null) && (float) $row['unit_price_paid'] > 0) {
                $price = (float) $row['unit_price_paid'];
            }

            $lp = is_numeric($row['lp'] ?? null) ? (float) $row['lp'] : 0.0;
            if (in_array($slug, self::SITE_PROFIT_PREPAID_AWARE_SLUGS, true) && ($row['ship_rule'] ?? null) === 'prepaid') {
                $ctx['ship_key'] = 'none';
            }
            $ship = $this->shipForSiteRow($row, $ctx);

            $metrics = $this->computeSkuSiteProfitPct($slug, $price, $lp, $ship, $ctx);
            $row['groi_pct'] = $metrics['groi_pct'];
            $row['gpft_pct'] = $metrics['gpft_pct'];
            $row['nroi_pct'] = $metrics['nroi_pct'];
            $row['npft_pct'] = $metrics['npft_pct'];
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, array{margin: float, ads: float, ship_key: string, is_temu: bool, is_temu2: bool, no_ads: bool}>
     */
    protected function siteProfitContextBySlug(): array
    {
        $pctByName = [];
        // Net take-home (percentage - ad_updates) per name; Newegg's analytics use this instead of the raw percentage.
        $netPctByName = [];
        try {
            if (Schema::hasTable('marketplace_percentages')) {
                $hasAdUpdates = Schema::hasColumn('marketplace_percentages', 'ad_updates');
                $cols = $hasAdUpdates ? ['marketplace', 'percentage', 'ad_updates'] : ['marketplace', 'percentage'];
                foreach (MarketplacePercentage::query()->get($cols) as $row) {
                    $key = strtolower(trim((string) ($row->marketplace ?? '')));
                    if ($key === '' || isset($pctByName[$key])) {
                        continue;
                    }
                    $pct = (float) $row->percentage;
                    $pctByName[$key] = $pct > 1 ? $pct / 100 : $pct;
                    $adUp = $hasAdUpdates && is_numeric($row->ad_updates ?? null) ? (float) $row->ad_updates : 0.0;
                    $net = $pct - $adUp;
                    $netPctByName[$key] = $net > 0 ? ($net > 1 ? $net / 100 : $net) : 0.80;
                }
            }
        } catch (\Throwable) {
            $pctByName = [];
            $netPctByName = [];
        }

        $adsByName = [];
        try {
            if (Schema::hasTable('channel_master_calculated_data')) {
                foreach (ChannelMasterCalculatedData::query()->get(['channel', 'ads_percentage', 'tacos_percentage']) as $row) {
                    $key = strtolower(trim((string) ($row->channel ?? '')));
                    if ($key === '' || isset($adsByName[$key])) {
                        continue;
                    }
                    $ads = $row->ads_percentage;
                    if ($ads === null || $ads === '') {
                        $ads = $row->tacos_percentage;
                    }
                    $adsByName[$key] = is_numeric($ads) ? (float) $ads : 0.0;
                }
            }
        } catch (\Throwable) {
            $adsByName = [];
        }

        $noAds = ['doba', 'purchasingpower', 'topdawg', 'shein', 'faire', 'temu2', 'alibaba'];
        // Prepaid-label channels: ship is not a seller cost, so GPFT/GROI/NPFT/NROI ignore it.
        $noShip = self::SITE_PROFIT_NO_SHIP_SLUGS;
        $out = [];

        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            if (! ($channel['enabled'] ?? false)) {
                continue;
            }
            $slug = (string) ($channel['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            // Row names exactly as each marketplace's own analytics page reads them from the Marketplace % page,
            // tried first. (BestBuy is "BestbuyUSA" there, which none of the channel-master spellings matched, so
            // BestBuy fell back to 80%; Temu 3 falls back to the Temu row; Newegg is "Neweggb2c".)
            $analyticsNames = match ($slug) {
                'amazon' => ['Amazon'],
                'aliexpress' => ['Aliexpress', 'AliExpress'],
                'alibaba' => ['Alibaba'],
                'reverb' => ['Reverb'],
                'newegg' => ['Neweggb2c', 'Newegg', 'Newwgg'],
                'shein' => ['Shein'],
                'topdawg' => ['TopDawg'],
                'temu' => ['Temu'],
                'temu2' => ['Temu 2', 'TemuTwo', 'Temu2'],
                'temu3' => ['Temu 3', 'TemuThree', 'Temu3', 'Temu'],
                'ebay1' => ['Ebay'],
                'ebay2' => ['EbayTwo', 'Ebay2'],
                'ebay3' => ['EbayThree', 'Ebay3'],
                'faire' => ['Faire'],
                'tiktok', 'tiktok2' => ['TiktokShop'],
                'pls' => ['PLS', 'Pls'],
                'purchasingpower' => ['Purchase', 'PurchasingPower'],
                'wayfair' => ['Wayfair'],
                'bestbuy' => ['BestbuyUSA', 'BestBuyUSA', 'BestBuy', 'Bestbuy'],
                'macy' => ['Macys', 'Macy'],
                'doba' => ['Doba'],
                'b5cb2b' => ['Business5Core', 'Business 5Core', 'Walmart'],
                default => [],
            };
            $candidates = array_merge(
                $analyticsNames,
                [$slug],
                $channel['mp_channel_keys'] ?? [],
                match ($slug) {
                    'ebay1' => ['Ebay', 'eBay', 'ebay'],
                    'ebay2' => ['EbayTwo', 'eBay 2'],
                    'ebay3' => ['EbayThree', 'eBay 3'],
                    'tiktok', 'tiktok2' => ['TiktokShop', 'TikTok Shop'],
                    'purchasingpower' => ['Purchase'],
                    'newegg' => ['Neweggb2c', 'Newegg', 'Newwgg'],
                    'bestbuy' => ['BestbuyUSA'],
                    default => [],
                }
            );
            $margin = 0.80;
            foreach ($candidates as $name) {
                $key = strtolower(trim((string) $name));
                if ($key !== '' && isset($pctByName[$key])) {
                    $margin = $slug === 'newegg' && isset($netPctByName[$key])
                        ? (float) $netPctByName[$key]
                        : (float) $pctByName[$key];
                    break;
                }
            }
            $ads = 0.0;
            // Ads% keeps the original channel-master lookup order (own channel first); the Temu fallback is margin-only.
            $adsCandidates = array_merge(
                array_values(array_diff($candidates, $analyticsNames)),
                match ($slug) {
                    'temu3' => array_slice($analyticsNames, 0, 3),
                    'b5cb2b' => array_slice($analyticsNames, 0, 2),
                    default => $analyticsNames,
                }
            );
            foreach ($adsCandidates as $name) {
                $key = strtolower(trim((string) $name));
                if ($key !== '' && isset($adsByName[$key])) {
                    $ads = (float) $adsByName[$key];
                    break;
                }
            }
            $out[$slug] = [
                'margin' => $margin > 0 ? $margin : 0.80,
                'ads' => in_array($slug, $noAds, true) ? 0.0 : $ads,
                'ship_key' => match (true) {
                    in_array($slug, $noShip, true) => 'none',
                    in_array($slug, ['temu', 'temu2', 'temu3'], true) => 'ship_temu',
                    in_array($slug, ['bestbuy', 'purchasingpower'], true) => 'ship_bb',
                    default => 'ship',
                },
                'is_temu' => $slug === 'temu',
                'is_temu2' => $slug === 'temu2',
                'no_ads' => in_array($slug, $noAds, true),
            ];
        }

        // Business5Core and B5C B2B are the same channel: always use the B5C B2B settings.
        if (isset($out['b5cb2b'])) {
            $out['business5core'] = $out['b5cb2b'];
        }

        return $out;
    }

    /**
     * @param  array{margin: float, ads: float, ship_key: string, is_temu: bool, is_temu2: bool, no_ads: bool}  $ctx
     * @return array{groi_pct: ?float, gpft_pct: ?float, nroi_pct: ?float, npft_pct: ?float}
     */
    protected function computeSkuSiteProfitPct(string $slug, float $price, float $lp, float $ship, array $ctx): array
    {
        $empty = ['groi_pct' => null, 'gpft_pct' => null, 'nroi_pct' => null, 'npft_pct' => null];
        if ($price <= 0) {
            return $empty;
        }

        $margin = (float) ($ctx['margin'] ?? 0.80);
        $ads = (float) ($ctx['ads'] ?? 0);
        $isTemu = ! empty($ctx['is_temu']);
        $isTemu2 = ! empty($ctx['is_temu2']);
        $noAds = ! empty($ctx['no_ads']) || $isTemu2;
        $shipKey = (string) ($ctx['ship_key'] ?? 'ship');
        if ($shipKey === 'none' || in_array($slug, self::SITE_PROFIT_NO_SHIP_SLUGS, true)) {
            $ship = 0.0;
        }

        if ($isTemu || $isTemu2) {
            $rPrice = TemuShopifySalesService::computeRPrice($price);
            $full = TemuShopifySalesService::computeFullTemuPrice($price);
            $gpft = $full > 0
                ? round(TemuShopifySalesService::computeGpftPercent($full, $margin, $lp, $ship), 2)
                : null;
            $groi = $lp > 0 && $rPrice > 0
                ? round(TemuShopifySalesService::computeGroiPercent($rPrice, $margin, $lp, $ship), 2)
                : null;
        } else {
            $gross = ($price * $margin) - $lp - $ship;
            $gpft = round(($gross / $price) * 100, 2);
            $groi = $lp > 0 ? round(($gross / $lp) * 100, 2) : null;
        }

        if ($gpft === null && $groi === null) {
            return $empty;
        }

        if ($noAds) {
            return [
                'groi_pct' => $groi,
                'gpft_pct' => $gpft,
                'nroi_pct' => $groi,
                'npft_pct' => $gpft,
            ];
        }

        $npft = $gpft !== null
            ? ($ads == 100.0 ? $gpft : round($gpft - $ads, 2))
            : null;
        if ($isTemu) {
            $nroi = $groi !== null
                ? ($ads == 100.0 ? $groi : round($groi - $ads, 2))
                : null;
        } else {
            $gross = ($price * $margin) - $lp - $ship;
            $adsPerUnit = $price * ($ads / 100);
            $nroi = $lp > 0 ? round((($gross - $adsPerUnit) / $lp) * 100, 2) : null;
        }

        return [
            'groi_pct' => $groi,
            'gpft_pct' => $gpft,
            'nroi_pct' => $nroi,
            'npft_pct' => $npft,
        ];
    }

    /**
     * @param  array{ship_key: string}  $ctx
     */
    protected function shipForSiteRow(array $row, array $ctx): float
    {
        $key = (string) ($ctx['ship_key'] ?? 'ship');
        if ($key === 'none') {
            return 0.0;
        }
        $v = $row[$key] ?? $row['ship'] ?? null;

        return is_numeric($v) ? (float) $v : 0.0;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, float>>
     */
    protected function listingPriceBySlugAndNorm(array $rows): array
    {
        $skusBySlug = [];
        foreach ($rows as $row) {
            $slug = (string) ($row['mm_slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            foreach ($this->rowLookupSkus($row) as $sku) {
                $skusBySlug[$slug][$sku] = true;
            }
        }

        $out = [];
        $allSkus = [];
        foreach ($skusBySlug as $skuSet) {
            foreach (array_keys($skuSet) as $sku) {
                $allSkus[$sku] = true;
            }
        }
        $shopifyBySku = $allSkus === []
            ? collect()
            : ShopifySku::mapByProductSkus(array_keys($allSkus));

        foreach ($skusBySlug as $slug => $skuSet) {
            $skus = array_keys($skuSet);
            $map = [];
            foreach ($this->listingPriceSourcesForSlug($slug) as $source) {
                $map = $map + $this->priceMapFromTable($source[0], $source[1], $source[2], $skus);
            }
            foreach ($skus as $sku) {
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm === '' || isset($map[$norm])) {
                    continue;
                }
                $shopify = $shopifyBySku->get($sku);
                $p = $shopify ? (float) ($shopify->price ?? 0) : 0.0;
                if ($p > 0) {
                    $map[$norm] = $p;
                }
            }
            $out[$slug] = $map;
        }

        return $out;
    }

    /**
     * Listing price tables used by each marketplace Analytics page.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function listingPriceSourcesForSlug(string $slug): array
    {
        return match ($slug) {
            'amazon' => [['amazon_datsheets', 'sku', 'price']],
            'ebay1' => [['ebay_metrics', 'sku', 'ebay_price']],
            'ebay2' => [['ebay_2_metrics', 'sku', 'ebay_price']],
            'ebay3' => [['ebay_3_metrics', 'sku', 'ebay_price']],
            'temu' => [['temu_metrics', 'sku', 'base_price'], ['temu_pricing', 'sku', 'base_price']],
            'temu2' => [['temu2_metrics', 'sku', 'base_price'], ['temu2_pricing', 'sku', 'base_price']],
            'reverb' => [['reverb_products', 'sku', 'price']],
            'shein' => [['shein_pricing_prices', 'sku', 'special_offer_price'], ['shein_pricing_prices', 'sku', 'price']],
            'faire' => [['faire_metric', 'sku', 'price']],
            // Same Doba price the Doba analytics page uses (doba_metrics.anticipated_income). The per-order column in
            // doba_daily_data is often empty, which dropped the row back to the order's own amount and gave -281% NROI
            // where /doba-tabulator shows 63%.
            'doba' => [['doba_metrics', 'sku', 'anticipated_income'], ['doba_daily_data', 'sku', 'anticipated_income']],
            // Same price as /wayfair-pricing (the uploaded Wayfair price), then the order's own unit price.
            'wayfair' => [['wayfair_pricing_prices', 'sku', 'price'], ['wayfair_daily_data', 'sku', 'unit_price']],
            'aliexpress' => [['aliexpress_pricing_prices', 'sku', 'price']],
            'alibaba' => [['alibaba_pricing_prices', 'sku', 'price'], ['alibaba_metrics', 'sku', 'price']],
            'topdawg' => [['topdawg_products', 'sku', 'price']],
            'purchasingpower' => [['purchasing_power_products', 'sku', 'price']],
            // Same live Best Buy price /bestbuy-pricing shows (bestbuy_usa_products.price). bestbuy_price_data can hold an
            // older / different price (e.g. 6.83 against a live 8.13), which showed -11% GPFT / -103% GROI where the
            // Best Buy page shows 2% / 21%.
            'bestbuy' => [['bestbuy_usa_products', 'sku', 'price'], ['bestbuy_price_data', 'sku', 'price']],
            'macy' => [['macys_price_data', 'sku', 'price'], ['macy_products', 'sku', 'price']],
            'newegg' => [['newegg_pricing_prices', 'sku', 'price']],
            'tiktok' => [['tiktok_metrics', 'sku', 'price'], ['tiktok_products', 'sku', 'price']],
            'tiktok2' => [['tiktok_products_two', 'sku', 'price']],
            default => [],
        };
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, float>
     */
    protected function priceMapFromTable(string $table, string $skuCol, string $priceCol, array $skus): array
    {
        if ($skus === [] || ! Schema::hasTable($table)) {
            return [];
        }
        try {
            if (! Schema::hasColumn($table, $skuCol) || ! Schema::hasColumn($table, $priceCol)) {
                return [];
            }
            $map = [];
            $lookup = array_values(array_unique(array_filter(array_merge(
                $skus,
                array_map('strtoupper', $skus)
            ))));
            DB::table($table)
                ->whereIn($skuCol, $lookup)
                ->get([$skuCol, $priceCol])
                ->each(function ($r) use (&$map, $skuCol, $priceCol) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($r->{$skuCol} ?? ''));
                    $p = (float) ($r->{$priceCol} ?? 0);
                    if ($norm !== '' && $p > 0 && ! isset($map[$norm])) {
                        $map[$norm] = $p;
                    }
                });

            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    protected function rowLookupSku(array $row): string
    {
        $skus = $this->rowLookupSkus($row);

        return $skus[0] ?? '';
    }

    /**
     * @return list<string>
     */
    protected function rowLookupSkus(array $row): array
    {
        $out = [];
        foreach (['sku', 'catalog_sku', 'display_sku', 'seller_sku', 'ext_code'] as $key) {
            $sku = trim((string) ($row[$key] ?? ''));
            $sku = preg_replace('/\s+\+\d+$/', '', $sku) ?? $sku;
            $sku = trim((string) $sku);
            if ($sku === '' || isset($out[$sku])) {
                continue;
            }
            $out[$sku] = $sku;
        }

        return array_values($out);
    }

    /**
     * CP, freight, LP, ship rates from product_master.Values (same keys as Product Master).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function attachCostShipDetailsToRows(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('product_master')) {
            return $rows;
        }

        $skus = [];
        foreach ($rows as $row) {
            foreach ($this->rowLookupSkus($row) as $sku) {
                $skus[$sku] = true;
            }
        }
        if ($skus === []) {
            return $rows;
        }

        $shopifyBySku = ShopifySku::mapByProductSkus(array_keys($skus));
        foreach ($shopifyBySku as $shopify) {
            $ssku = trim((string) ($shopify->sku ?? ''));
            if ($ssku !== '') {
                $skus[$ssku] = true;
            }
        }

        $scalar = static function (array $values, string ...$keys) {
            $lookup = [];
            foreach ($values as $k => $v) {
                $lookup[strtolower((string) $k)] = $v;
            }
            foreach ($keys as $key) {
                $hit = $lookup[strtolower($key)] ?? null;
                if ($hit === null || $hit === '') {
                    continue;
                }
                if (is_numeric($hit)) {
                    return 0 + $hit;
                }
                $trimmed = trim((string) $hit);
                if ($trimmed === '') {
                    continue;
                }
                $numeric = str_replace(',', '', $trimmed);
                if (is_numeric($numeric)) {
                    return 0 + $numeric;
                }

                return $trimmed;
            }

            return null;
        };

        $byNorm = [];
        try {
            ProductMaster::query()
                ->whereIn('sku', array_keys($skus))
                ->get(['sku', 'Values'])
                ->each(function ($product) use (&$byNorm, $scalar) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($product->sku ?? ''));
                    if ($norm === '' || isset($byNorm[$norm])) {
                        return;
                    }
                    $values = is_array($product->Values)
                        ? $product->Values
                        : (is_string($product->Values) ? (json_decode($product->Values, true) ?: []) : []);

                    $l = $scalar($values, 'l');
                    $w = $scalar($values, 'w');
                    $h = $scalar($values, 'h');
                    $frght = $scalar($values, 'frght', 'freight', 'frg');
                    if (($frght === null || $frght === '') && is_numeric($l) && is_numeric($w) && is_numeric($h)) {
                        $cbm = (((float) $l * 2.54) * ((float) $w * 2.54) * ((float) $h * 2.54)) / 1000000;
                        $frght = round($cbm * 200, 2);
                    }

                    $lp = $scalar($values, 'lp');
                    if (($lp === null || $lp === '' || (is_numeric($lp) && (float) $lp <= 0)) && isset($product->lp) && is_numeric($product->lp)) {
                        $lp = (float) $product->lp;
                    }

                    $ship = $scalar($values, 'ship');
                    if (($ship === null || $ship === '') && isset($product->ship) && is_numeric($product->ship)) {
                        $ship = (float) $product->ship;
                    }

                    $shipBb = ProductMasterShipBb::forPricing($values, $product);
                    if ($shipBb <= 0) {
                        $shipBb = $scalar($values, 'ship_bb');
                        if (($shipBb === null || $shipBb === '') && isset($product->ship_bb) && is_numeric($product->ship_bb)) {
                            $shipBb = (float) $product->ship_bb;
                        }
                    }

                    $storedTemu = ProductMasterTemuShip::stored($values, $product);
                    if ($storedTemu === null) {
                        $storedTemu = $scalar($values, 'ship_temu');
                    }
                    $shipTemu = $storedTemu;
                    if ($shipTemu === null) {
                        $computedTemu = ProductMasterTemuShip::forPricing($values, $product);
                        $shipTemu = $computedTemu > 0 ? $computedTemu : null;
                    } else {
                        $shipTemu = round((float) $shipTemu, 2);
                    }

                    $byNorm[$norm] = [
                        'cp' => $scalar($values, 'cp'),
                        'frght' => is_numeric($frght) ? round((float) $frght, 2) : $frght,
                        'lp' => is_numeric($lp) ? round((float) $lp, 2) : $lp,
                        'ship' => is_numeric($ship) ? round((float) $ship, 2) : $ship,
                        'ship_temu' => $shipTemu,
                        'ship_bb' => is_numeric($shipBb) ? round((float) $shipBb, 2) : $shipBb,
                        'l' => $l,
                        'w' => $w,
                        'h' => $h,
                        'wt_act' => $scalar($values, 'wt_act'),
                        'wt_decl' => $scalar($values, 'wt_decl'),
                    ];
                });
        } catch (\Throwable) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $empty = [
                'cp' => null,
                'frght' => null,
                'lp' => null,
                'ship' => null,
                'ship_temu' => null,
                'ship_bb' => null,
            ];
            $extra = $empty;
            foreach ($this->rowLookupSkus($row) as $sku) {
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '' && isset($byNorm[$norm])) {
                    $extra = $byNorm[$norm];
                    break;
                }
                $shopify = $shopifyBySku->get($sku);
                if ($shopify) {
                    $sNorm = ShopifySku::normalizeSkuForShopifyLookup((string) ($shopify->sku ?? ''));
                    if ($sNorm !== '' && isset($byNorm[$sNorm])) {
                        $extra = $byNorm[$sNorm];
                        break;
                    }
                }
            }
            foreach ($extra as $k => $v) {
                if (in_array($k, ['l', 'w', 'h', 'wt_act', 'wt_decl'], true)
                    && array_key_exists($k, $row)
                    && $row[$k] !== null
                    && $row[$k] !== '') {
                    continue;
                }
                $row[$k] = $v;
            }
        }
        unset($row);

        return $rows;
    }
}
