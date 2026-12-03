<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\FourSellerOrder;
use App\Services\FourSellerOrderImportService;
use Illuminate\Http\Request;

class FourSellerOrderUploadController extends Controller
{
    public function index()
    {
        return view('channels.fourseller-orders-upload', [
            'total' => FourSellerOrder::count(),
            'recent' => FourSellerOrder::orderByDesc('id')->limit(50)->get([
                'platform', 'shop_name', 'order_number', 'platform_order_status', 'shop_sku',
                'quantity', 'order_total', 'currency', 'tracking_no', 'create_time',
            ]),
        ]);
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
