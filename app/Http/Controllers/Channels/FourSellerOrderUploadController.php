<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\FourSellerOrder;
use App\Services\FourSellerOrderImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FourSellerOrderUploadController extends Controller
{
    private const PER_PAGE_OPTIONS = [50, 100, 250, 500, 1000];

    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 100);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 100;
        }
        $from = $this->dateOrNull($request->query('from'));
        $to = $this->dateOrNull($request->query('to'));
        $shop = trim((string) $request->query('shop', ''));
        $status = trim((string) $request->query('status', ''));

        $filtered = function () use ($from, $to, $shop, $status) {
            $q = FourSellerOrder::query();
            if ($from) {
                $q->where('create_time', '>=', $from.' 00:00:00');
            }
            if ($to) {
                $q->where('create_time', '<=', $to.' 23:59:59');
            }
            if ($shop !== '') {
                $q->where('shop_name', $shop);
            }
            if ($status !== '') {
                $q->where('platform_order_status', $status);
            }

            return $q;
        };

        // Money columns repeat on every line of an order, so take them once per order.
        $perOrder = $filtered()
            ->selectRaw('platform, shop_name, order_number, SUM(quantity) AS units,
                MAX(subtotal) AS subtotal, MAX(total_shipping_fee) AS ship_rec, MAX(total_tax) AS tax,
                MAX(total_discount) AS discount, MAX(order_total) AS order_total,
                MAX(logistics_shipping_fee) AS ship_spent')
            ->groupBy('platform', 'shop_name', 'order_number');

        $t = DB::query()->fromSub($perOrder, 'o')->selectRaw('COUNT(*) AS orders,
            COALESCE(SUM(units),0) AS units, COALESCE(SUM(subtotal),0) AS subtotal,
            COALESCE(SUM(ship_rec),0) AS ship_rec, COALESCE(SUM(ship_spent),0) AS ship_spent,
            COALESCE(SUM(tax),0) AS tax, COALESCE(SUM(discount),0) AS discount,
            COALESCE(SUM(order_total),0) AS order_total')->first();

        return view('channels.fourseller-orders-upload', [
            'total' => FourSellerOrder::count(),
            'totals' => $t,
            'rows' => $filtered()->count(),
            'filters' => compact('from', 'to', 'shop', 'status'),
            'shops' => FourSellerOrder::whereNotNull('shop_name')->distinct()->orderBy('shop_name')->pluck('shop_name'),
            'statuses' => FourSellerOrder::whereNotNull('platform_order_status')->distinct()->orderBy('platform_order_status')->pluck('platform_order_status'),
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'recent' => $filtered()->orderByDesc('id')->paginate($perPage, [
                'platform', 'shop_name', 'order_number', 'platform_order_status', 'shop_sku',
                'quantity', 'order_total', 'currency', 'tracking_no', 'create_time',
            ])->withQueryString(),
        ]);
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
