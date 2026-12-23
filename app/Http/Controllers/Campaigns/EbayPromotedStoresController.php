<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\EbayPromotedStoreChargeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class EbayPromotedStoresController extends Controller
{
    public function index()
    {
        return view('campaign.ebay-promoted-stores');
    }

    public function data(): JsonResponse
    {
        $names = DB::table('ebay_promoted_store_campaigns')->pluck('name', 'campaign_id');
        $rawKeys = [];

        $rows = DB::table('ebay_promoted_store_charges')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get()
            ->map(function ($row) use ($names, &$rawKeys) {
                $raw = json_decode($row->raw, true) ?: [];
                $rawKeys += array_fill_keys(array_keys($raw), true);

                return [
                    'account' => $row->account,
                    'charged_at' => $row->entry_date
                        ? CarbonImmutable::parse($row->entry_date, 'UTC')->setTimezone('Asia/Kolkata')->format('Y-m-d H:i')
                        : null,
                    'click_date' => $row->click_date,
                    'campaign_id' => $row->campaign_id,
                    'campaign_name' => $names[$row->campaign_id] ?? '',
                    'clicks' => $row->clicks,
                    'avg_cpc' => $row->avg_cpc,
                    'amount' => (float) $row->amount,
                    'raw' => $raw,
                ];
            });

        $lastFetched = DB::table('ebay_promoted_store_charges')->max('updated_at');

        return response()->json([
            'data' => $rows,
            'raw_keys' => array_keys($rawKeys),
            'last_fetched' => $lastFetched,
        ]);
    }

    public function fetch(EbayPromotedStoreChargeService $charges): JsonResponse
    {
        set_time_limit(300);
        $results = [];
        $errors = [];

        foreach (array_keys(EbayPromotedStoreChargeService::ACCOUNTS) as $account) {
            try {
                $results[$account] = $charges->sync($account);
            } catch (Throwable $e) {
                $errors[$account] = $e->getMessage();
                Log::error('Promoted Stores charge fetch failed', ['account' => $account, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['results' => $results, 'errors' => $errors]);
    }

    public function saveCampaignName(Request $request): JsonResponse
    {
        $input = $request->validate([
            'campaign_id' => ['required', 'string', 'regex:/^\d{1,30}$/'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);
        $name = trim((string) ($input['name'] ?? ''));
        $table = DB::table('ebay_promoted_store_campaigns');

        if ($name === '') {
            $table->where('campaign_id', $input['campaign_id'])->delete();
        } else {
            $table->upsert(
                [['campaign_id' => $input['campaign_id'], 'name' => $name, 'created_at' => now(), 'updated_at' => now()]],
                ['campaign_id'],
                ['name', 'updated_at']
            );
        }

        return response()->json(['name' => $name]);
    }
}
