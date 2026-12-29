<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TikTokDashboardBadges;
use App\Services\TikTokGmvAdsSyncService;
use App\Services\TikTok2GmvMaxCampaignStore;
use App\Services\TikTokGmvMaxCampaignStore;
use App\Services\TikTokGmvMaxCreativeStore;
use App\Services\TikTokGmvMaxPushService;
use App\Services\TikTokGmvMaxReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Receives GMV Max spend per TikTok product from a job that runs outside India
 * (TikTok blocks this server's IP). Protected by a shared secret header.
 */
class TikTokGmvMaxIngestController extends Controller
{
    public function ingest(Request $request, TikTokGmvAdsSyncService $sync): JsonResponse
    {
        $expected = trim((string) config('services.tiktok_ads.gmv_ingest_key'));
        $given = (string) $request->header('X-Ingest-Key', '');
        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $data = $request->validate([
            'range' => ['required', 'in:L30,L1'],
            'rows' => ['present', 'array', 'max:50000'],
        ]);

        $rows = [];
        foreach ($data['rows'] as $key => $value) {
            // Accept {"itemId": spend} or [{"item_id": "...", "spend": 1.2}, ...]
            if (is_array($value)) {
                $itemId = (string) ($value['item_id'] ?? '');
                $spend = (float) ($value['spend'] ?? 0);
            } else {
                $itemId = (string) $key;
                $spend = (float) $value;
            }
            if ($itemId === '' || ! preg_match('/^\d{5,25}$/', $itemId) || $spend <= 0) {
                continue;
            }
            $rows[$itemId] = ($rows[$itemId] ?? 0) + $spend;
        }

        TikTokGmvMaxReportService::storeUploadedSpend($data['range'], $rows);
        $applied = $sync->applyUploadedGmvMaxSpend($data['range']);

        return response()->json([
            'ok' => true,
            'range' => $data['range'],
            'received_items' => count($rows),
            'applied_to_table' => $applied,
        ]);
    }

    /**
     * Campaign-level totals (cost, SKU orders, gross revenue, ROI) like the Ads Manager export.
     */
    public function campaigns(Request $request): JsonResponse
    {
        $response = $this->storeCampaigns($request, TikTokGmvMaxCampaignStore::class);
        if ($response->isSuccessful()) {
            // Save badge history as data arrives, so each data day keeps its own last value.
            rescue(fn () => TikTokDashboardBadges::snapshot());
            // Tells the sync job to also pull Lifetime (heavy) when it has not arrived for a day.
            $response->setData(array_merge($response->getData(true), [
                'lifetime_due' => rescue(fn () => ! DB::table(TikTokGmvMaxCampaignStore::SYNC_TABLE)
                    ->where('store', TikTokGmvMaxCampaignStore::TABLE)
                    ->where('report_range', 'LT')
                    ->where('fetched_at', '>=', now()->subHours(20))
                    ->exists(), false),
            ]));
        }

        return $response;
    }

    /**
     * Creative (video) level report rows, raw TikTok `dimensions` / `metrics` per row.
     */
    public function creatives(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $data = $request->validate([
            'range' => ['required', 'in:'.implode(',', TikTokGmvMaxCreativeStore::RANGES)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'rows' => ['present', 'array', 'max:20000'],
        ]);

        $saved = TikTokGmvMaxCreativeStore::replaceRange(
            $data['range'],
            $data['start_date'] ?? null,
            $data['end_date'] ?? null,
            $data['rows']
        );
        // Impressions / clicks / CTR / CVR badges come from the creative rows.
        rescue(fn () => TikTokDashboardBadges::snapshot());

        return response()->json(['ok' => true, 'range' => $data['range'], 'creatives_saved' => $saved]);
    }

    /**
     * Same as campaigns(), for the TikTok 2 store / ad account.
     */
    public function campaignsTwo(Request $request): JsonResponse
    {
        return $this->storeCampaigns($request, TikTok2GmvMaxCampaignStore::class);
    }

    /**
     * @param  class-string<TikTokGmvMaxCampaignStore>  $store
     */
    private function storeCampaigns(Request $request, string $store): JsonResponse
    {
        $expected = trim((string) config('services.tiktok_ads.gmv_ingest_key'));
        $given = (string) $request->header('X-Ingest-Key', '');
        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $data = $request->validate([
            'range' => ['required', 'in:'.implode(',', $store::RANGES)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'campaigns' => ['present', 'array', 'max:5000'],
        ]);

        $saved = $store::replaceRange(
            $data['range'],
            $data['start_date'] ?? null,
            $data['end_date'] ?? null,
            $data['campaigns']
        );

        return response()->json(['ok' => true, 'range' => $data['range'], 'campaigns_saved' => $saved]);
    }

    /**
     * Relay job: claim the budget changes that wait to be pushed to TikTok.
     */
    public function pushPending(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        return response()->json(['ok' => true, 'jobs' => TikTokGmvMaxPushService::claimPending()]);
    }

    /**
     * Relay job: result of one push (TikTok accepted it or not, and the budget TikTok reports afterwards).
     */
    public function pushResult(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'ok' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
            'budget' => ['nullable', 'numeric'],
        ]);

        $found = TikTokGmvMaxPushService::recordResult(
            (int) $data['id'],
            (bool) $data['ok'],
            $data['message'] ?? null,
            isset($data['budget']) ? (float) $data['budget'] : null
        );

        return response()->json(['ok' => $found]);
    }

    private function authorized(Request $request): bool
    {
        $expected = trim((string) config('services.tiktok_ads.gmv_ingest_key'));
        $given = (string) $request->header('X-Ingest-Key', '');

        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }
}
