<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\TikTokGmvMaxCampaignStore;
use App\Services\TikTokGmvMaxCreativeStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TikTok dashboard: campaign table fed by the /tiktok-gmv-max-campaigns data endpoint,
 * creative (video) table fed by the creatives sync.
 */
class TiktokDashboardController extends Controller
{
    public function index()
    {
        return view('campaign.tiktok.tiktok_dashboard');
    }

    public function creatives(Request $request): JsonResponse
    {
        $range = strtoupper((string) $request->query('range', 'L30'));
        if (! in_array($range, TikTokGmvMaxCreativeStore::RANGES, true)) {
            $range = 'L30';
        }

        $rows = TikTokGmvMaxCreativeStore::rows($range);

        // Campaign name / status / budget for the campaign each creative belongs to.
        $campaigns = [];
        foreach (TikTokGmvMaxCampaignStore::rows($range) as $c) {
            $campaigns[(string) $c['campaign_id']] = $c;
        }
        foreach ($rows as &$row) {
            $c = $campaigns[(string) $row['campaign_id']] ?? null;
            $row['campaign_name'] = $c['campaign_name'] ?? null;
            $row['campaign_status'] = $c['status'] ?? null;
        }
        unset($row);

        $cost = array_sum(array_map(fn ($r) => (float) $r['cost'], $rows));
        $orders = array_sum(array_map(fn ($r) => (int) $r['sku_orders'], $rows));
        $revenue = array_sum(array_map(fn ($r) => (float) $r['gross_revenue'], $rows));
        $impressions = array_sum(array_map(fn ($r) => (int) $r['impressions'], $rows));
        $clicks = array_sum(array_map(fn ($r) => (int) $r['clicks'], $rows));
        $first = $rows[0] ?? [];

        return response()->json([
            'success' => true,
            'range' => $range,
            'data' => $rows,
            'sums' => [
                'creatives' => count($rows),
                'cost' => round($cost, 2),
                'sku_orders' => $orders,
                'gross_revenue' => round($revenue, 2),
                'impressions' => $impressions,
                'clicks' => $clicks,
                'roi' => $cost > 0 ? round($revenue / $cost, 2) : null,
            ],
            'period_start' => $first['period_start'] ?? null,
            'period_end' => $first['period_end'] ?? null,
            'fetched_at' => $first['fetched_at'] ?? null,
        ]);
    }
}
