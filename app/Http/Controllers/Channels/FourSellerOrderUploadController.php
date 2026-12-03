<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\FourSellerOrder;
use App\Services\FourSellerOrderImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FourSellerOrderUploadController extends Controller
{
    /** Sortable / filterable table columns (field => column). */
    private const COLUMNS = [
        'platform', 'shop_name', 'order_number', 'platform_order_status', 'product_id', 'product_name', 'shop_sku',
        'stock_sku', 'title', 'variant_name', 'unit_price', 'quantity', 'sales_link', 'create_time', 'paid_time',
        'latest_ship_date', 'shipped_time', 'latest_delivery_date', 'cancel_time', 'cancel_reason', 'fulfilment_option',
        'shipping_warehouse', 'ship_from', 'tracking_no', 'fulfilment_type', 'shipping_service', 'buyer_name',
        'recipient_name', 'phone', 'email', 'country', 'state_or_region', 'city', 'zip_code', 'address1', 'address2',
        'full_address', 'weight_unit', 'weight', 'length_unit', 'length', 'width', 'height', 'buyer_notes',
        'seller_notes', 'subtotal', 'total_shipping_fee', 'total_tax', 'total_discount', 'order_total', 'currency',
        'platform_marker', 'source_url', 'product_picture', 'package_number', 'internal_notes',
        'logistics_shipping_fee', 'platform_number', 'fba_order_id', 'delivery_instructions',
    ];

    private const DATES = ['create_time', 'paid_time', 'latest_ship_date', 'shipped_time', 'latest_delivery_date', 'cancel_time'];

    private const SEARCHABLE = ['order_number', 'shop_sku', 'stock_sku', 'tracking_no', 'product_name', 'buyer_name', 'recipient_name', 'platform_number'];

    public function index()
    {
        return view('channels.fourseller-orders-upload');
    }

    /** Tabulator remote pagination: ?page=&size=&sort[0][field]=&sort[0][dir]=&filter[0][field]=&filter[0][value]= */
    public function data(Request $request)
    {
        $size = (int) $request->input('size', 100);
        $size = $size > 0 ? min($size, 5000) : 100;
        $query = $this->filtered($request);

        foreach ((array) $request->input('sort', []) as $sort) {
            $field = (string) ($sort['field'] ?? '');
            $dir = strtolower((string) ($sort['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            if ($field === 'ship_diff') {
                $query->orderByRaw('(COALESCE(total_shipping_fee, 0) - COALESCE(logistics_shipping_fee, 0)) '.$dir);

                continue;
            }
            if (in_array($field, self::COLUMNS, true)) {
                $query->orderBy($field, $dir);
            }
        }
        $query->orderByDesc('create_time')->orderByDesc('id');

        $page = $query->paginate($size, ['*'], 'page', max(1, (int) $request->input('page', 1)));
        $rows = collect($page->items())->map(function (FourSellerOrder $row) {
            $out = $row->only(self::COLUMNS);
            foreach (self::DATES as $date) {
                $out[$date] = $row->{$date}?->format('Y-m-d H:i');
            }
            $out['id'] = $row->id;
            $out['ship_diff'] = $row->logistics_shipping_fee === null && $row->total_shipping_fee === null
                ? null
                : round((float) $row->total_shipping_fee - (float) $row->logistics_shipping_fee, 2);

            return $out;
        });

        return response()->json(['last_page' => $page->lastPage(), 'total' => $page->total(), 'data' => $rows]);
    }

    public function summary(Request $request)
    {
        // Money columns repeat on every line of an order, so take them once per order.
        $perOrder = $this->filtered($request)
            ->reorder()
            ->selectRaw('platform, shop_name, order_number, SUM(quantity) AS units,
                MAX(subtotal) AS subtotal, MAX(total_shipping_fee) AS ship_rec, MAX(total_tax) AS tax,
                MAX(total_discount) AS discount, MAX(order_total) AS order_total,
                MAX(logistics_shipping_fee) AS ship_spent')
            ->groupBy('platform', 'shop_name', 'order_number');

        $t = DB::query()->fromSub($perOrder->toBase(), 'o')->selectRaw('COUNT(*) AS orders,
            COALESCE(SUM(units),0) AS units, COALESCE(SUM(subtotal),0) AS subtotal,
            COALESCE(SUM(ship_rec),0) AS ship_rec, COALESCE(SUM(ship_spent),0) AS ship_spent,
            COALESCE(SUM(tax),0) AS tax, COALESCE(SUM(discount),0) AS discount,
            COALESCE(SUM(order_total),0) AS order_total')->first();
        $t->ship_diff = round((float) $t->ship_rec - (float) $t->ship_spent, 2);
        $t->rows = $this->filtered($request)->count();

        return response()->json([
            'totals' => $t,
            'total_all' => FourSellerOrder::count(),
            'filters' => [
                'shops' => $this->distinct('shop_name'),
                'statuses' => $this->distinct('platform_order_status'),
            ],
        ]);
    }

    private function filtered(Request $request): Builder
    {
        $query = FourSellerOrder::query();

        $from = $this->dateOrNull($request->input('from'));
        $to = $this->dateOrNull($request->input('to'));
        if ($from) {
            $query->where('create_time', '>=', $from.' 00:00:00');
        }
        if ($to) {
            $query->where('create_time', '<=', $to.' 23:59:59');
        }
        foreach (['shop_name' => 'shop', 'platform_order_status' => 'status'] as $column => $param) {
            $value = trim((string) $request->input($param, ''));
            if ($value !== '') {
                $query->where($column, $value);
            }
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
            if (! in_array($field, self::COLUMNS, true) || $value === null || $value === '') {
                continue;
            }
            $query->where($field, 'like', '%'.$value.'%');
        }

        return $query;
    }

    /** @return list<string> */
    private function distinct(string $column): array
    {
        return FourSellerOrder::query()
            ->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit(200)
            ->pluck($column)->map(fn ($v) => (string) $v)->all();
    }

    private function dateOrNull(mixed $v): ?string
    {
        $v = trim((string) $v);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    public function template(FourSellerOrderImportService $service)
    {
        return response($service->templateContents(), 200, [
            'Content-Type' => 'text/tab-separated-values; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="fourseller_orders_template.tsv"',
        ]);
    }

    /** Step 1: receive the file, validate + spool it, tell the browser how many rows to send through. */
    public function prepare(Request $request, FourSellerOrderImportService $service)
    {
        $request->validate(['file' => ['required', 'file', 'max:51200']]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['txt', 'tsv', 'csv', 'xlsx', 'xls'], true)) {
            return response()->json(['message' => 'Upload a .txt, .tsv, .csv or .xlsx file.'], 422);
        }

        try {
            @set_time_limit(300);

            return response()->json($service->prepare($file->getRealPath(), $ext));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Step 2 (repeated): save the next slice of rows. */
    public function chunk(Request $request, FourSellerOrderImportService $service)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:36'],
            'offset' => ['required', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        try {
            return response()->json($service->processChunk($data['token'], (int) $data['offset'], (int) ($data['limit'] ?? 200)));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
