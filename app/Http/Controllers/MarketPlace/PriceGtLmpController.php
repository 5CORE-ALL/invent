<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\LmpTotalHistory;
use App\Support\Marketplace\PriceGtLmpChannelCounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * LMP Issues — live Price > LMP counts per analytics channel.
 */
class PriceGtLmpController extends Controller
{
    public function index()
    {
        return view('market-places.Price_gt_lmp');
    }

    public function getData()
    {
        try {
            $data = collect(PriceGtLmpChannelCounts::masterRows(false))->values();
            $total = (int) $data->sum('price_gt_lmp');
            $history = LmpTotalHistory::lmpIssues();
            $history->record($total);

            return response()->json([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'total_price_gt_lmp' => $total,
                'previous' => $history->previous(),
                'today' => LmpTotalHistory::today(),
            ]);
        } catch (\Throwable $e) {
            Log::error('LMP Issues getData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /** Daily LMP Issues totals for the badge history dot. days=0 is lifetime. */
    public function chartData(Request $request)
    {
        $days = max(0, (int) $request->query('days', 30));

        try {
            return response()->json([
                'success' => true,
                'data' => LmpTotalHistory::lmpIssues()->series($days),
                'today' => LmpTotalHistory::today(),
            ]);
        } catch (\Throwable $e) {
            Log::error('LMP Issues chartData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function report(Request $request)
    {
        $channel = (string) $request->input('channel', '');
        $count = (int) $request->input('count', 0);
        if (PriceGtLmpChannelCounts::resolveKey($channel) === null) {
            return response()->json(['success' => false, 'message' => 'Unknown channel'], 422);
        }

        PriceGtLmpChannelCounts::storeReported($channel, $count);

        return response()->json(['success' => true]);
    }
}
