<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\TikTokGmvMaxCampaignStore;
use App\Services\TikTokGmvMaxCreativeStore;
use App\Services\TikTokSbgtRule;
use App\Services\TikTokGmvMaxPushService;
use App\Support\TikTokAdsSkuResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GMV Max campaign totals straight from TikTok (same columns as the Ads Manager export).
 */
class TiktokGmvMaxCampaignsController extends Controller
{
    /** @return class-string<TikTokGmvMaxCampaignStore> */
    protected function campaignStore(): string
    {
        return TikTokGmvMaxCampaignStore::class;
    }

    /** @return array<string, string> product_id/sku_id => sku */
    protected function skuMap(): array
    {
        return TikTokAdsSkuResolver::productIdToSkuMap();
    }

    /** @return array<string, array{impressions: mixed, clicks: mixed, orders: mixed}> */
    protected function creativeTotals(string $range): array
    {
        return TikTokGmvMaxCreativeStore::totalsByCampaign($range);
    }

    /** @return array<string, mixed> variables for the page view */
    protected function viewData(): array
    {
        return [
            'account' => 'tt1',
            'accountLabel' => 'TikTok',
            'dataUrl' => route('tiktok.gmv.max.campaigns.data'),
            'pushUrl' => route('tiktok.gmv.max.campaigns.push.budget'),
            'bulkUrl' => route('tiktok.gmv.max.campaigns.push.budgets'),
            'pushLogUrl' => route('tiktok.gmv.max.campaigns.push.log'),
            'pushEnabled' => true,
            'emptyMessage' => 'No GMV Max campaign data yet — it is uploaded by the daily GitHub job.',
        ];
    }

    public function index()
    {
        return view('campaign.tiktok.tiktok_gmv_max_campaigns', $this->viewData());
    }

    public function data(Request $request): JsonResponse
    {
        $range = strtoupper((string) $request->query('range', 'L30'));
        $store = $this->campaignStore();
        if (! in_array($range, $store::RANGES, true)) {
            $range = 'L30';
        }

        $rows = $store::rows($range);
        $skuMap = $this->skuMap();
        // impressions / clicks only exist per video: sum them up to the campaign
        try {
            $creativeTotals = $this->creativeTotals($range);
        } catch (\Throwable) {
            $creativeTotals = [];
        }
        // L30 spend per campaign for the "L30 Spend" column (same figure whichever range is shown)
        $l30Spend = [];
        try {
            foreach (($range === 'L30' ? $rows : $store::rows('L30')) as $l30) {
                $l30Spend[(string) ($l30['campaign_id'] ?? '')] = (float) ($l30['cost'] ?? 0);
            }
        } catch (\Throwable) {
            $l30Spend = [];
        }
        // Lifetime totals per campaign (range LT, pulled by the sync job) for the Lifetime columns
        $lifetime = [];
        try {
            foreach ($store::rows('LT') as $lt) {
                $lifetime[(string) ($lt['campaign_id'] ?? '')] = $lt;
            }
        } catch (\Throwable) {
            $lifetime = [];
        }
        // Suggested budget (Sbgt): the rule always runs on the campaign's L30 spend + ACOS, whatever range is shown
        $sbgtEnabled = TikTokSbgtRule::enabled();
        $sbgtByCampaign = [];
        try {
            $bands = TikTokSbgtRule::bands();
            foreach (! $sbgtEnabled ? [] : ($range === 'L30' ? $rows : $store::rows('L30')) as $c) {
                $sbgtByCampaign[(string) ($c['campaign_id'] ?? '')] = TikTokSbgtRule::match((float) ($c['cost'] ?? 0), (float) ($c['gross_revenue'] ?? 0), $bands);
            }
        } catch (\Throwable) {
            $sbgtByCampaign = [];
        }
        foreach ($rows as &$row) {
            $sb = $sbgtByCampaign[(string) ($row['campaign_id'] ?? '')] ?? null;
            $row['sbgt'] = $sb['sbgt'] ?? null;
            $row['sbgt_label'] = $sb['label'] ?? null;
            $row['sbgt_color'] = $sb['color'] ?? null;
            $t = $creativeTotals[(string) ($row['campaign_id'] ?? '')] ?? null;
            $row['impressions'] = $t['impressions'] ?? null;
            $row['clicks'] = $t['clicks'] ?? null;
            $row['creative_orders'] = $t['orders'] ?? null;
            // CVR % = creative orders / creative clicks (same video-level basis, so it never mixes
            // the campaign-wide order count with the partial click count)
            $row['cvr'] = ($t && $t['clicks'] > 0) ? round($t['orders'] / $t['clicks'] * 100, 2) : null;
            $ids = json_decode((string) ($row['item_group_ids'] ?? ''), true);
            $skus = [];
            foreach (is_array($ids) ? $ids : [] as $id) {
                if (isset($skuMap[(string) $id])) {
                    $skus[$skuMap[(string) $id]] = true;
                }
            }
            $row['skus'] = implode(', ', array_keys($skus));
            $row['l30_spend'] = $l30Spend[(string) ($row['campaign_id'] ?? '')] ?? null;
            $lt = $lifetime[(string) ($row['campaign_id'] ?? '')] ?? null;
            $row['lt_cost'] = $lt ? (float) $lt['cost'] : null;
            $row['lt_sku_orders'] = $lt ? (int) $lt['sku_orders'] : null;
            $row['lt_gross_revenue'] = $lt ? (float) $lt['gross_revenue'] : null;
            $row['lt_roi'] = ($lt && (float) $lt['cost'] > 0) ? round((float) $lt['gross_revenue'] / (float) $lt['cost'], 2) : null;
            $row['lt_acos'] = ($lt && (float) $lt['gross_revenue'] > 0) ? round((float) $lt['cost'] / (float) $lt['gross_revenue'] * 100, 2) : null;
            $row['acos'] = (float) $row['gross_revenue'] > 0 ? round((float) $row['cost'] / (float) $row['gross_revenue'] * 100, 2) : null;
            $row['products'] = is_array($ids) ? count($ids) : 0;
            unset($row['item_group_ids']);
        }
        unset($row);
        $cost = array_sum(array_map(fn ($r) => (float) $r['cost'], $rows));
        $orders = array_sum(array_map(fn ($r) => (int) $r['sku_orders'], $rows));
        $revenue = array_sum(array_map(fn ($r) => (float) $r['gross_revenue'], $rows));
        $first = $rows[0] ?? [];

        return response()->json([
            'success' => true,
            'range' => $range,
            'sbgt_enabled' => $sbgtEnabled,
            'data' => $rows,
            'sums' => [
                'campaigns' => count($rows),
                'cost' => round($cost, 2),
                'sku_orders' => $orders,
                'gross_revenue' => round($revenue, 2),
                'roi' => $cost > 0 ? round($revenue / $cost, 2) : null,
                'cost_per_order' => $orders > 0 ? round($cost / $orders, 2) : null,
            ],
            'period_start' => $first['period_start'] ?? null,
            'period_end' => $first['period_end'] ?? null,
            'fetched_at' => $first['fetched_at'] ?? null,
        ]);
    }

    /**
     * Queue a daily-budget change; the GitHub relay job pushes it to TikTok within minutes.
     */
    public function pushBudget(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campaign_id' => ['required', 'string', 'max:40'],
            'budget' => ['required', 'numeric'],
        ]);

        try {
            $row = TikTokGmvMaxPushService::queueBudget(
                $data['campaign_id'],
                (float) $data['budget'],
                optional($request->user())->name ?? optional($request->user())->email
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'queued' => $row]);
    }

    /**
     * Queue daily-budget changes for many campaigns at once (the "Push budgets" modal).
     * Every item goes through the same limits as a single push; refused items come back with the reason.
     */
    
    public function pushBudgets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.campaign_id' => ['required', 'string', 'max:40'],
            'items.*.budget' => ['required', 'numeric'],
        ]);

        $by = optional($request->user())->name ?? optional($request->user())->email;
        $queued = 0;
        $results = [];
        foreach ($data['items'] as $item) {
            try {
                TikTokGmvMaxPushService::queueBudget((string) $item['campaign_id'], (float) $item['budget'], $by);
                $queued++;
                $results[] = ['campaign_id' => (string) $item['campaign_id'], 'ok' => true];
            } catch (\InvalidArgumentException $e) {
                $results[] = ['campaign_id' => (string) $item['campaign_id'], 'ok' => false, 'message' => $e->getMessage()];
            }
        }

        return response()->json([
            'success' => $queued > 0,
            'queued' => $queued,
            'refused' => count($results) - $queued,
            'results' => $results,
        ], $queued > 0 ? 200 : 422);
    }

    public function pushLog(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => TikTokGmvMaxPushService::recent(50)]);
    }
}
