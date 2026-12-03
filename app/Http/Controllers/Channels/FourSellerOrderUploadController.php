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

    public function store(Request $request, FourSellerOrderImportService $service)
    {
        $request->validate(['file' => ['required', 'file', 'max:51200']]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['txt', 'tsv', 'csv', 'xlsx', 'xls'], true)) {
            return back()->withErrors(['file' => 'Upload a .txt, .tsv, .csv or .xlsx file.']);
        }

        try {
            $result = $service->import($file->getRealPath(), $ext);
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return back()->with('import_result', $result);
    }
}
