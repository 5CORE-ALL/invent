<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\DepopAdsSheetRow;
use App\Services\DepopAdsSheetImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Depop Ads page (/depop-ads): upload the Depop sales / fees export; "Boosting fee" is the Depop ad spend.
 */
class DepopAdsController extends Controller
{
    public function index()
    {
        return view('campaign.depop.depop-ads');
    }

    public function data(): JsonResponse
    {
        if (! Schema::hasTable('depop_ads_sheet_rows')) {
            return response()->json(['success' => true, 'data' => [], 'last_upload' => null]);
        }

        $rows = DepopAdsSheetRow::query()
            ->orderByDesc('sale_date')->orderByDesc('id')
            ->limit(50000)
            ->get(['id', 'sale_date', 'sale_time', 'listing_date', 'bundle', 'buyer', 'brand', 'sku', 'description', 'size',
                'item_price', 'buyer_shipping_cost', 'total', 'usps_cost', 'depop_fee', 'depop_payments_fee',
                'buyer_marketplace_fee', 'boosting_fee', 'payment_type', 'estimated_payout_date', 'payout_arrival_date',
                'category', 'us_sales_tax', 'refunded_to_buyer', 'fees_refunded_to_seller'])
            ->map(function ($r) {
                $a = $r->toArray();
                foreach (['sale_date', 'listing_date', 'estimated_payout_date', 'payout_arrival_date'] as $d) {
                    $a[$d] = $r->getRawOriginal($d);
                }

                return $a;
            })->values();

        $last = DepopAdsSheetRow::query()->orderByDesc('updated_at')->first(['source_file', 'uploaded_by', 'updated_at']);

        return response()->json([
            'success' => true,
            'data' => $rows,
            'last_upload' => $last ? [
                'file' => $last->source_file,
                'by' => $last->uploaded_by,
                'at' => optional($last->updated_at)->format('Y-m-d H:i'),
            ] : null,
        ]);
    }

    public function upload(Request $request, DepopAdsSheetImporter $importer): JsonResponse
    {
        // No mime rule on purpose: the sheet may be a .csv, .tsv, .txt, .xlsx or a custom extension.
        $request->validate(['sheet' => ['required', 'file', 'max:30720']]);
        $file = $request->file('sheet');

        try {
            @set_time_limit(0);
            $result = $importer->import(
                $file->getRealPath(),
                $file->getClientOriginalName(),
                optional($request->user())->name ?? optional($request->user())->email
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Depop ads upload failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Upload failed: '.$e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'result' => $result]);
    }
}
