<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\ShopifyInvHistoryService;
use Illuminate\Http\Request;

class ShopifyInvHistoryController extends Controller
{
    public function previous(ShopifyInvHistoryService $history)
    {
        return response()->json($history->previousBySku());
    }

    public function history(Request $request, ShopifyInvHistoryService $history)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json([]);
        }
        $days = (int) $request->input('days', 30);

        return response()->json($history->historyForSku($sku, $days));
    }
}
