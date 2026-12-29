<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\TikTokDashboardBadges;
use App\Services\TikTokGmvMaxCampaignStore;
use App\Services\TikTokGmvMaxCreativeStore;
use App\Services\TikTokSbgtRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TikTok dashboard: campaign table fed by the /tiktok-gmv-max-campaigns data endpoint,
 * creative (video) table fed by the creatives sync.
 */
class TiktokDashboardController extends Controller
{
    public function index()
    {
        return view('campaign.tiktok.tiktok_dashboard', ['autoPushOn' => TikTokSbgtRule::autoPushEnabled()]);
    }

    /** Auto Push switch. Turning it ON needs the Sbgt rule to be ON (otherwise there is nothing to push). */
    public function saveAutoPush(Request $request): JsonResponse
    {
        $on = $request->boolean('enabled');
        if ($on && ! TikTokSbgtRule::enabled()) {
            return response()->json(['success' => false, 'error' => 'Switch the Sbgt rule ON (Sbgt Rule button) before turning Auto Push on.'], 422);
        }
        try {
            TikTokSbgtRule::setAutoPush($on);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'enabled' => TikTokSbgtRule::autoPushEnabled()]);
    }

    /** Current Sbgt rule bands (defaults when nothing is saved yet). */
    public function getRule(): JsonResponse
    {
        return response()->json(['bands' => TikTokSbgtRule::bands(), 'enabled' => TikTokSbgtRule::enabled()]);
    }

    /**
     * Save the Sbgt rule. This only stores the bands - saving never pushes anything. Budgets are queued
     * only when someone clicks a Push button on the page (POST tiktok.gmv.max.campaigns.push.budgets).
     */
    public function saveRule(Request $request): JsonResponse
    {
        try {
            $bands = TikTokSbgtRule::save((array) $request->input('bands', []), $request->boolean('enabled'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => 'Could not save the rule: ' . $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'rule' => ['bands' => $bands, 'enabled' => TikTokSbgtRule::enabled()]]);
    }

    /**
     * Page load: saves today's value of every badge (rolling history) and returns the previous day's
     * values + today's, so the page can paint a green / red / yellow / grey dot on each badge.
     */
    public function badgeTones(): JsonResponse
    {
        try {
            $current = TikTokDashboardBadges::snapshot();
            $prev = TikTokDashboardBadges::previous();
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return response()->json([
            'success' => true,
            'today' => now()->toDateString(),
            'fresh' => TikTokDashboardBadges::isFresh(),
            'current' => $current,
            'prev_date' => $prev['date'],
            'prev' => $prev['values'],
        ]);
    }

    /** Daily history of one badge (card y|e|a|p, metric key, days — 0 = everything saved). */
    public function badgeHistory(Request $request): JsonResponse
    {
        $card = (string) $request->query('card', '');
        $metric = (string) $request->query('metric', '');
        $days = max(0, min(3650, (int) $request->query('days', 30)));
        if (! isset(TikTokDashboardBadges::CARDS[$card]) || ! in_array($metric, TikTokDashboardBadges::CARDS[$card], true)) {
            return response()->json(['success' => false, 'error' => 'Unknown badge'], 422);
        }

        return response()->json([
            'success' => true, 'card' => $card, 'metric' => $metric, 'days' => $days,
            'data' => TikTokDashboardBadges::series($card, $metric, $days),
        ]);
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
        // The API has no video title / account: take them from the Seller Center export uploaded
        // on the raw-data pages (tiktok_campaign_reports), matched by video ID.
        $videos = [];
        if ($rows !== [] && Schema::hasTable('tiktok_campaign_reports')) {
            $ids = array_values(array_unique(array_map(fn ($r) => (string) $r['item_id'], $rows)));
            foreach (array_chunk($ids, 500) as $chunk) {
                $found = DB::table('tiktok_campaign_reports')
                    ->whereIn('video_id', $chunk)
                    ->orderByDesc('id')
                    ->get(['video_id', 'video_title', 'tiktok_account', 'creative_type', 'time_posted', 'authorization_type']);
                foreach ($found as $v) {
                    $videos[(string) $v->video_id] ??= $v; // newest upload wins
                }
            }
        }

        foreach ($rows as &$row) {
            $v = $videos[(string) $row['item_id']] ?? null;
            if ($v) {
                $row['title'] = $row['title'] ?: $v->video_title;
                $row['tt_account'] = $row['tt_account'] ?: $v->tiktok_account;
                $row['content_type'] = $row['content_type'] ?: $v->creative_type;
                $row['time_posted'] = $v->time_posted;
                $row['authorization_type'] = $v->authorization_type;
            }
            // TikTok post IDs are snowflakes: the top bits are the Unix time the video was created.
            if (empty($row['time_posted']) && preg_match('/^\d{15,25}$/', (string) $row['item_id'])) {
                $ts = ((int) $row['item_id']) >> 32;
                if ($ts > 1500000000 && $ts < 2200000000) {
                    $row['time_posted'] = gmdate('Y-m-d H:i', $ts).' UTC';
                }
            }
            // Creatives in GMV Max are videos; AUTHORIZATION_NEEDED is TikTok's own delivery status.
            $row['is_product_card'] = str_starts_with((string) $row['item_id'], '-');
            $row['content_type'] = $row['content_type'] ?: 'Video';
            if (empty($row['authorization_type']) && ($row['status'] ?? '') === 'AUTHORIZATION_NEEDED') {
                $row['authorization_type'] = 'Needed';
            }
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
