<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\TikTok2GmvMaxCampaignStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TikTok 2 dashboard: campaign table with the same columns as TikTok 1.
 */
class Tiktok2DashboardController extends Controller
{
    public function index()
    {
        return view('campaign.tiktok.tiktok2_dashboard');
    }

    public function data(Request $request): JsonResponse
    {
        $range = strtoupper((string) $request->query('range', 'L30'));
        if (! in_array($range, TikTok2GmvMaxCampaignStore::RANGES, true)) {
            $range = 'L30';
        }

        $rows = TikTok2GmvMaxCampaignStore::rows($range);
        $first = $rows[0] ?? [];
        $cost = array_sum(array_map(fn ($r) => (float) $r['cost'], $rows));
        $orders = array_sum(array_map(fn ($r) => (int) $r['sku_orders'], $rows));
        $revenue = array_sum(array_map(fn ($r) => (float) $r['gross_revenue'], $rows));
        $growth = array_sum(array_map(fn ($r) => (float) ($r['growth_investment'] ?? 0), $rows));

        $data = array_map(fn (array $r) => [
            'campaign_id' => (string) $r['campaign_id'],
            'campaign_name' => $r['campaign_name'] ?? null,
            'budget' => isset($r['budget']) ? (float) $r['budget'] : null,
            'cost' => (float) $r['cost'],
            'growth_investment' => isset($r['growth_investment']) ? (float) $r['growth_investment'] : null,
            'sku_orders' => (int) $r['sku_orders'],
            'cost_per_order' => isset($r['cost_per_order']) ? (float) $r['cost_per_order'] : null,
            'gross_revenue' => (float) $r['gross_revenue'],
            'roi' => isset($r['roi']) ? (float) $r['roi'] : null,
            'active_upgrades' => isset($r['active_upgrades']) ? (int) $r['active_upgrades'] : null,
            'currency' => $r['currency'] ?? 'USD',
        ], $rows);

        return response()->json([
            'success' => true,
            'range' => $range,
            'data' => $data,
            'sums' => [
                'campaigns' => count($rows),
                'cost' => round($cost, 2),
                'growth_investment' => round($growth, 2),
                'sku_orders' => $orders,
                'gross_revenue' => round($revenue, 2),
                'roi' => $cost > 0 ? round($revenue / $cost, 2) : null,
            ],
            'period_start' => $first['period_start'] ?? null,
            'period_end' => $first['period_end'] ?? null,
            'fetched_at' => $first['fetched_at'] ?? null,
        ]);
    }
}
