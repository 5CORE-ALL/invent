<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\VeeqoBillingShipment;
use App\Services\Veeqo\LabelSourceSpendSync;
use App\Services\Veeqo\OrderSkuLookup;
use App\Services\Veeqo\VeeqoBillingCustomerZone;
use App\Services\Veeqo\VeeqoBillingOrderWeight;
use App\Services\Veeqo\VeeqoBillingSync;
use App\Support\BackgroundArtisan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Arr;

class VeeqoBillingController extends Controller
{
    /** Sortable / filterable table columns (field => column). */
    private const COLUMNS = [
        'shipment_id', 'label_source', 'allocation_id', 'order_id', 'order_number', 'order_status', 'channel_name', 'channel_type',
        'warehouse_name', 'order_created_at', 'order_shipped_at', 'shipment_created_at', 'outbound_shipment_date',
        'carrier_id', 'carrier_name', 'carrier_slug', 'provider_type', 'sub_carrier_id', 'service_type', 'service_name',
        'short_service_name', 'service_carrier_name', 'tracking_number', 'tracking_status', 'tracking_billed',
        'tracking_cancelled', 'tracking_used', 'in_transit_at', 'delivered_at', 'cancelled_at', 'returned_to_sender_at',
        'label_cost', 'label_currency', 'surcharge_total', 'carrier_fee_total', 'total_cost', 'insured_value',
        'shipment_weight', 'allocation_weight', 'weight_unit', 'has_return_label', 'shipped_by', 'order_total_price',
        'order_subtotal_price', 'order_delivery_cost', 'order_currency', 'delivery_method', 'line_item_count', 'skus',
        'veeqo_updated_at',
    ];

    private const SEARCHABLE = ['order_number', 'tracking_number', 'skus', 'channel_name', 'service_name', 'sub_carrier_id', 'shipped_by'];

    public function index()
    {
        return view('channels.veeqo-billing');
    }

    /**
     * Tabulator remote pagination: ?page=&size=&sort[0][field]=&sort[0][dir]=&filter[0][field]=&filter[0][value]=
     */
    public function data(Request $request)
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return response()->json(['last_page' => 1, 'data' => [], 'total' => 0]);
        }

        $this->refreshLocalSources();

        $size = (int) $request->input('size', 100);
        $size = $size > 0 ? min($size, 5000) : 100;
        $query = $this->filtered($request);

        foreach ((array) $request->input('sort', []) as $sort) {
            $field = (string) ($sort['field'] ?? '');
            $dir = strtolower((string) ($sort['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            if ($field === 'ship_diff') {
                $query->orderByRaw('(COALESCE(order_delivery_cost, 0) - COALESCE(total_cost, 0)) '.$dir);

                continue;
            }
            if (in_array($field, self::COLUMNS, true)) {
                $query->orderBy($field, $dir);
            }
        }
        $query->orderByDesc('shipment_created_at')->orderByDesc('shipment_id');

        $page = $query->paginate($size, ['*'], 'page', max(1, (int) $request->input('page', 1)));
        $rows = collect($page->items())->map(function (VeeqoBillingShipment $row) {
            $out = $row->only(self::COLUMNS);
            if (is_array($row->order_lines ?? null) && $row->order_lines !== []) {
                $out['order_lines'] = $row->order_lines;
            }
            $out['customer_zip'] = $row->customer_zip ?? null;
            foreach ((array) ($row->charges ?? []) as $charge) {
                $id = strtoupper(trim((string) ($charge['chargeId'] ?? '')));
                if ($id !== '') {
                    $out['charge_'.$id] = round((float) ($out['charge_'.$id] ?? 0) + (float) ($charge['value'] ?? 0), 2);
                }
            }
            foreach (['order_created_at', 'order_shipped_at', 'shipment_created_at', 'outbound_shipment_date', 'in_transit_at', 'delivered_at', 'cancelled_at', 'returned_to_sender_at', 'veeqo_updated_at'] as $date) {
                $out[$date] = $row->{$date}?->format('Y-m-d H:i');
            }

            return $out;
        });

        $noSku = $rows->filter(fn ($r) => trim((string) ($r['skus'] ?? '')) === '' && ! empty($r['order_number']))->pluck('order_number')->unique()->values()->all();
        if ($noSku !== []) {
            $skus = app(OrderSkuLookup::class)->forOrders($noSku);
            $rows = $rows->map(function ($r) use ($skus) {
                if (trim((string) ($r['skus'] ?? '')) === '' && isset($skus[$r['order_number'] ?? ''])) {
                    $r['skus'] = $skus[$r['order_number']];
                }

                return $r;
            });
        }

        $rows = app(VeeqoBillingOrderWeight::class)->apply($rows->all());
        $rows = app(VeeqoBillingCustomerZone::class)->apply($rows);

        return response()->json([
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'data' => $rows,
        ]);
    }

    public function summary(Request $request)
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return response()->json(['totals' => [], 'charge_ids' => [], 'sync' => []]);
        }

        $this->refreshLocalSources();
        $filtered = $this->filtered($request);
        $totals = (clone $filtered)
            ->selectRaw('COUNT(*) as shipments')
            ->selectRaw('COUNT(DISTINCT order_id) as orders')
            ->selectRaw('SUM(CASE WHEN label_cost IS NOT NULL THEN 1 ELSE 0 END) as labelled')
            ->selectRaw('COALESCE(SUM(label_cost), 0) as label_cost')
            ->selectRaw('COALESCE(SUM(surcharge_total), 0) as surcharge_total')
            ->selectRaw('COALESCE(SUM(carrier_fee_total), 0) as carrier_fee_total')
            ->selectRaw('COALESCE(SUM(total_cost), 0) as total_cost')
            ->selectRaw('MIN(shipment_created_at) as first_at')
            ->selectRaw('MAX(shipment_created_at) as last_at')
            ->toBase()
            ->first();
        if ($totals) {
            $totals->ship_received = $this->shippingReceived($filtered);
            $totals->ship_diff = round((float) $totals->ship_received - (float) $totals->total_cost, 2);
        }

        return response()->json([
            'totals' => $totals,
            'charge_ids' => $this->chargeIds(),
            'filters' => [
                'carriers' => $this->distinct('sub_carrier_id'),
                'channels' => $this->distinct('channel_name'),
                'statuses' => $this->distinct('tracking_status'),
            ],
            'sync' => app(VeeqoBillingSync::class)->status() + [
                'rows' => VeeqoBillingShipment::query()->count(),
                'last_row_at' => VeeqoBillingShipment::query()->max('updated_at'),
            ],
        ]);
    }

    /**
     * Sum of the Ship 2B Recd column for every row the filters match (not just the page).
     * Each row is priced like the table: Shipping Master slab rate for the order's total weight.
     */
    public function shipRecdTotal(Request $request)
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return response()->json(['ship_recd_total' => 0, 'priced' => 0, 'short' => 0, 'rows' => 0]);
        }

        $this->refreshLocalSources();
        $key = 'veeqo_billing_ship_recd_total:'.md5(json_encode($request->query()));
        $result = Cache::remember($key, 120, function () use ($request) {
            @set_time_limit(300);

            return $this->computeShipRecdTotal($this->filtered($request));
        });

        return response()->json($result);
    }

    /**
     * @return array{ship_recd_total: float, priced: int, short: int, rows: int}
     */
    private function computeShipRecdTotal(Builder $filtered): array
    {
        $columns = ['id', 'order_number', 'skus', 'total_cost'];
        if (Schema::hasColumn('veeqo_billing_shipments', 'order_lines')) {
            $columns[] = 'order_lines';
        }

        $weights = app(VeeqoBillingOrderWeight::class);
        $total = 0.0;
        $priced = 0;
        $short = 0;
        $rows = 0;
        (clone $filtered)
            ->reorder()
            ->select($columns)
            ->toBase()
            ->orderBy('id')
            ->chunkById(2500, function ($chunk) use ($weights, &$total, &$priced, &$short, &$rows) {
                $batch = [];
                foreach ($chunk as $row) {
                    $batch[] = [
                        'order_number' => $row->order_number,
                        'skus' => $row->skus,
                        'order_lines' => $row->order_lines ?? null,
                        'total_cost' => $row->total_cost,
                    ];
                }
                foreach ($weights->apply($batch) as $row) {
                    $rows++;
                    if ($row['ship_recd'] === null) {
                        continue;
                    }
                    $priced++;
                    $total += (float) $row['ship_recd'];
                    if (! empty($row['ship_short'])) {
                        $short++;
                    }
                }
            }, 'id');

        return [
            'ship_recd_total' => round($total, 2),
            'priced' => $priced,
            'short' => $short,
            'rows' => $rows,
        ];
    }

    public function show(int $shipmentId)
    {
        $row = VeeqoBillingShipment::query()->where('shipment_id', $shipmentId)->firstOrFail();

        return response()->json(['shipment' => $row->raw_shipment, 'row' => $row->only(self::COLUMNS)]);
    }

    /**
     * Pull orders updated since the last sync. The 1-year backfill runs from the command line.
     */
    public function syncNow()
    {
        $lock = Cache::lock('veeqo_billing_sync_now', 900);
        if (! $lock->get()) {
            return response()->json(['success' => false, 'message' => 'A Veeqo billing sync is already running.'], 409);
        }
        try {
            @set_time_limit(900);
            Artisan::call('veeqo:sync-billing');
            $output = trim(Artisan::output());
            $lines = array_values(array_filter(explode("\n", $output)));

            return response()->json(['success' => true, 'message' => end($lines) ?: 'Sync finished.']);
        } finally {
            $lock->release();
        }
    }

    /**
     * Called by the page on load and every few minutes. Starts the incremental sync in the background
     * (at most once per 5 minutes across all open tabs) so nobody has to click "Sync now".
     */
    public function autoSync()
    {
        $last = app(VeeqoBillingSync::class)->status()['last_incremental_at'] ?? null;
        $fresh = $last && Carbon::parse($last)->gt(now()->subMinutes(5));
        if ($fresh || ! Cache::add('veeqo_billing_auto_sync_started', 1, 300)) {
            return response()->json(['started' => false, 'last_incremental_at' => $last]);
        }
        if (Cache::get('veeqo_billing_sync_now')) {
            return response()->json(['started' => false, 'last_incremental_at' => $last]);
        }

        BackgroundArtisan::start('veeqo:sync-billing', 'veeqo-billing.log');

        return response()->json(['started' => true, 'last_incremental_at' => $last]);
    }

    private function filtered(Request $request): Builder
    {
        $query = VeeqoBillingShipment::query();

        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from !== '') {
            $query->where('shipment_created_at', '>=', $from.' 00:00:00');
        }
        if ($to !== '') {
            $query->where('shipment_created_at', '<=', $to.' 23:59:59');
        }
        foreach (['sub_carrier_id' => 'carrier', 'channel_name' => 'channel', 'tracking_status' => 'status'] as $column => $param) {
            $value = trim((string) $request->input($param, ''));
            if ($value !== '') {
                $query->where($column, $value);
            }
        }
        $source = trim((string) $request->input('source', ''));
        if ($source !== '' && Schema::hasColumn('veeqo_billing_shipments', 'label_source')) {
            if ($source === 'GOFO') {
                $query->where(function (Builder $q) {
                    $q->where('label_source', 'GOFO')
                        ->orWhere('carrier_name', 'GOFO')
                        ->orWhere('sub_carrier_id', 'GOFO')
                        ->orWhere('service_carrier_name', 'like', '%GOFO%');
                });
            } elseif (in_array($source, LabelSourceSpendSync::SOURCES, true)) {
                $query->where('label_source', $source);
            }
        }
        $label = (string) $request->input('label', '');
        if ($label === 'with') {
            $query->whereNotNull('label_cost');
        } elseif ($label === 'without') {
            $query->whereNull('label_cost');
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                foreach (self::SEARCHABLE as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        foreach ((array) $request->input('filter', []) as $filter) {
            $field = (string) ($filter['field'] ?? '');
            $value = $filter['value'] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if ($field === 'sku') {
                $query->where('skus', 'like', '%'.$value.'%');

                continue;
            }
            if (! in_array($field, self::COLUMNS, true)) {
                continue;
            }
            $query->where($field, 'like', '%'.$value.'%');
        }

        // Zone is worked out from the customer's pin (not a stored column), so find the matching rows first.
        $zones = array_values(array_filter(
            array_map('trim', explode(',', (string) $request->input('zones', ''))),
            fn ($z) => $z === 'none' || (ctype_digit($z) && (int) $z >= 1 && (int) $z <= 9)
        ));
        if ($zones !== []) {
            $ids = $this->idsForZones(clone $query, $zones, $request);
            $query->whereIn('id', $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * ids of the rows whose customer zone (Z1-Z9, or "none" when unknown) is in $zones.
     *
     * @param  list<string>  $zones
     * @return list<int>
     */
    private function idsForZones(Builder $base, array $zones, Request $request): array
    {
        sort($zones);
        $key = 'veeqo_billing_zone_ids:'.md5(json_encode([
            Arr::except($request->query(), ['page', 'size', 'sort', 'zones']),
            $zones,
        ]));

        return Cache::remember($key, 120, function () use ($base, $zones) {
            @set_time_limit(300);
            $columns = ['id', 'order_number'];
            if (Schema::hasColumn('veeqo_billing_shipments', 'customer_zip')) {
                $columns[] = 'customer_zip';
            }
            $zoneService = app(VeeqoBillingCustomerZone::class);
            $ids = [];
            $base->reorder()
                ->select($columns)
                ->toBase()
                ->orderBy('id')
                ->chunkById(2500, function ($chunk) use ($zoneService, $zones, &$ids) {
                    $batch = [];
                    foreach ($chunk as $row) {
                        $batch[] = [
                            'id' => $row->id,
                            'order_number' => $row->order_number,
                            'customer_zip' => $row->customer_zip ?? null,
                        ];
                    }
                    foreach ($zoneService->apply($batch) as $row) {
                        $zone = $row['zone'] ?? null;
                        // The zone can come back as 5, "5" or "Zone 5".
                        $label = ($zone !== null && preg_match('/(\d+)/', (string) $zone, $m)) ? (string) (int) $m[1] : 'none';
                        if (in_array($label, $zones, true)) {
                            $ids[] = (int) $row['id'];
                        }
                    }
                }, 'id');

            return $ids;
        });
    }

    /**
     * Buyer shipping on the order, once per order. A split shipment would otherwise
     * count the same delivery charge on every label.
     */
    private function shippingReceived(Builder $filtered): float
    {
        $perOrder = (clone $filtered)->reorder();
        if (Schema::hasColumn('veeqo_billing_shipments', 'label_source')) {
            $orderKey = "CASE WHEN label_source IS NULL OR label_source = '' OR label_source = 'Veeqo' THEN CONCAT('veeqo:', order_id) WHEN order_number IS NULL OR order_number = '' THEN CONCAT('row:', id) ELSE CONCAT(label_source, ':', order_number) END";
            $perOrder = $perOrder
                ->selectRaw('MAX(order_delivery_cost) as delivery')
                ->groupBy(DB::raw($orderKey));
        } else {
            $perOrder = $perOrder
                ->select('order_id')
                ->selectRaw('MAX(order_delivery_cost) as delivery')
                ->groupBy('order_id');
        }

        $sum = DB::query()
            ->fromSub($perOrder->toBase(), 'ship_orders')
            ->selectRaw('COALESCE(SUM(delivery), 0) as ship_received')
            ->value('ship_received');

        return round((float) $sum, 2);
    }

    /**
     * @return list<string>
     */
    private function chargeIds(): array
    {
        return Cache::remember('veeqo_billing_charge_ids', 600, function () {
            $ids = [];
            VeeqoBillingShipment::query()
                ->whereNotNull('charges')
                ->where('charges', '!=', '[]')
                ->select(['id', 'charges'])
                ->orderByDesc('id')
                ->limit(20000)
                ->get()
                ->each(function ($row) use (&$ids) {
                    foreach ((array) $row->charges as $charge) {
                        $id = strtoupper(trim((string) ($charge['chargeId'] ?? '')));
                        if ($id !== '') {
                            $ids[$id] = true;
                        }
                    }
                });
            $ids = array_keys($ids);
            usort($ids, fn ($a, $b) => $a === 'BASE_RATE' ? -1 : ($b === 'BASE_RATE' ? 1 : strcmp($a, $b)));

            return $ids;
        });
    }

    /**
     * Shopify, GoShippo and 4Seller rows are already in the database. Copy them in
     * before the table and the badges are built. ShipStation and the GoShippo API
     * run from Sync now, because those calls leave the server.
     */
    private function refreshLocalSources(): void
    {
        $sync = app(LabelSourceSpendSync::class);
        if (! $sync->ready() || Cache::has('label_source_spend_done')) {
            return;
        }
        $lock = Cache::lock('label_source_spend', 180);
        if (! $lock->get()) {
            return;
        }
        try {
            if (! Cache::has('label_source_spend_done')) {
                $sync->syncLocal();
                Cache::put('label_source_spend_done', 1, 600);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * @return list<string>
     */
    private function distinct(string $column): array
    {
        return DB::table('veeqo_billing_shipments')
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->limit(200)
            ->pluck($column)
            ->map(fn ($v) => (string) $v)
            ->all();
    }
}
