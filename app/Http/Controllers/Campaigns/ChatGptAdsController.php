<?php

namespace App\Http\Controllers\Campaigns;

use App\Models\ProductMaster;
use App\Services\OpenAiAdsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * ChatGPT Ads Tabulator page (/chatgpt-ads).
 *
 * Basic SKU columns come from the shared base; L30 delivery (impressions / clicks / spend) is merged in from the
 * OpenAI Advertiser API, matching the product-feed item_id to the SKU.
 */
class ChatGptAdsController extends AdsTabulatorController
{
    private const INSIGHT_DAYS = 30;

    /** Datasets offered on the raw data page, grouped as in its dropdown. */
    private const RAW_DATASETS = [
        'Performance' => ['campaign' => 'Insights by campaign', 'ad_group' => 'Insights by ad group', 'ad' => 'Insights by ad'],
        'Breakdowns' => ['country' => 'By country', 'device' => 'By device', 'platform' => 'By platform', 'product' => 'By product'],
        'Account setup' => [
            'account' => 'Ad account', 'campaigns' => 'Campaigns', 'ad_groups' => 'Ad groups', 'ads' => 'Ads',
            'custom_audiences' => 'Custom audiences', 'feeds' => 'Product feeds', 'feed_uploads' => 'Feed uploads',
            'audit_logs' => 'Change history',
        ],
        'Conversions' => [
            'conversions' => 'Conversions by campaign', 'pixels' => 'Pixels',
            'event_settings' => 'Conversion event settings', 'events' => 'Pixel events (last 15 minutes)',
        ],
    ];

    protected function viewName(): string
    {
        return 'campaign.chatgpt.chatgpt-ads';
    }

    protected function channelKey(): string
    {
        return 'chatgpt_ads_tabulator';
    }

    protected function pageTitle(): string
    {
        return 'ChatGPT Ads';
    }

    protected function dataRouteName(): string
    {
        return 'chatgpt.ads.data';
    }

    protected function extraProductColumns(): array
    {
        return ['title60', 'title100', 'title150', 'bullet1', 'product_description'];
    }

    /**
     * Ad copy used by the row Preview button. Limits are the ChatGPT chat_card limits: title 3-50, body max 100 chars.
     *
     * @return array<string, mixed>
     */
    protected function extraRowFields(ProductMaster $pm): array
    {
        $clean = fn ($v) => trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)));
        $title = $clean($pm->title60) ?: ($clean($pm->title100) ?: $clean($pm->title150));
        $body = $clean($pm->bullet1) ?: $clean($pm->product_description);

        return [
            'ad_title' => $title !== '' ? $title : null,
            'ad_body' => $body !== '' ? $body : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    protected function baseRows(): array
    {
        $rows = parent::baseRows();
        $bySku = $this->productInsights();

        foreach ($rows as &$row) {
            $m = $bySku[strtoupper(trim((string) $row['sku']))] ?? null;
            $impr = $m['impressions'] ?? null;
            $clicks = $m['clicks'] ?? null;
            $spend = $m['spend'] ?? null;
            $row['gpt_impressions'] = $impr;
            $row['gpt_clicks'] = $clicks;
            $row['gpt_spend'] = $spend !== null ? round($spend, 2) : null;
            $row['gpt_ctr'] = ($impr ?? 0) > 0 ? round(($clicks / $impr) * 100, 2) : null;
            $row['gpt_cpc'] = ($clicks ?? 0) > 0 ? round($spend / $clicks, 2) : null;
        }
        unset($row);

        return $rows;
    }

    /**
     * Account-level L30 numbers + campaign list for the page header (and a quick way to see the API is connected).
     */
    public function summary(OpenAiAdsService $ads): JsonResponse
    {
        if (! $ads->isConfigured()) {
            return response()->json(['connected' => false, 'message' => 'ChatGPT Ads API key is not configured.'], 200);
        }

        try {
            $account = $ads->adAccount();
            $campaigns = $ads->campaigns();
            $insights = $ads->campaignInsights(self::INSIGHT_DAYS);
        } catch (\Throwable $e) {
            Log::warning('ChatGPT Ads summary failed: '.$e->getMessage());

            return response()->json(['connected' => false, 'message' => $e->getMessage()], 200);
        }

        $tot = ['impressions' => 0, 'clicks' => 0, 'spend' => 0.0];
        foreach ($insights as $r) {
            $tot['impressions'] += (int) ($r['campaign_impressions'] ?? $r['impressions'] ?? 0);
            $tot['clicks'] += (int) ($r['campaign_clicks'] ?? $r['clicks'] ?? 0);
            $tot['spend'] += (float) ($r['campaign_spend'] ?? $r['spend'] ?? 0);
        }

        return response()->json([
            'connected' => true,
            'account' => [
                'id' => $account['id'] ?? null,
                'name' => $account['account_name'] ?? $account['name'] ?? null,
                'brand_name' => $account['brand_name'] ?? null,
                'currency' => $account['currency_code'] ?? 'USD',
                'timezone' => $account['timezone'] ?? null,
                'status' => $account['status'] ?? null,
            ],
            'campaigns' => count($campaigns),
            'days' => self::INSIGHT_DAYS,
            'impressions' => $tot['impressions'],
            'clicks' => $tot['clicks'],
            'spend' => round($tot['spend'], 2),
        ]);
    }

    /** Raw Tabulator page (/chatgpt-ads/raw): API rows exactly as returned. */
    public function raw(OpenAiAdsService $ads)
    {
        return view('campaign.chatgpt.chatgpt-ads-raw', [
            'accountId' => $ads->accountId(),
            'dataUrl' => route('chatgpt.ads.raw.data'),
            'groups' => self::RAW_DATASETS,
        ]);
    }

    public function rawData(Request $request, OpenAiAdsService $ads): JsonResponse
    {
        $input = $request->validate([
            'dataset' => ['nullable', Rule::in(array_keys(array_merge(...array_values(self::RAW_DATASETS))))],
            'days' => 'nullable|in:7,30,90',
            'granularity' => 'nullable|in:daily,none',
        ]);
        $dataset = $input['dataset'] ?? 'campaign';
        $days = (int) ($input['days'] ?? self::INSIGHT_DAYS);
        $breakdown = isset(self::RAW_DATASETS['Breakdowns'][$dataset]);
        // Daily segmented reports drop most rows, so breakdowns are always period totals.
        $granularity = $breakdown ? 'none' : ($input['granularity'] ?? 'daily');

        if (! $ads->isConfigured()) {
            return response()->json(['data' => [], 'message' => 'ChatGPT Ads API key is not configured.']);
        }

        try {
            // Cached briefly so switching datasets or reloading doesn't burn the API rate limit.
            $payload = Cache::remember("chatgpt_ads:raw:{$dataset}:{$days}:{$granularity}", now()->addMinutes(5), function () use ($ads, $dataset, $breakdown, $days, $granularity) {
                $range = $ads->lastDaysRange($days);
                $rows = $this->rawRows($ads, $dataset, $granularity, $range);
                $dates = json_decode($range, true);
                $dated = isset(self::RAW_DATASETS['Performance'][$dataset])
                    || $breakdown
                    || $dataset === 'conversions';

                return [
                    'data' => array_map(fn (array $row) => $this->flattenRow($row), $rows),
                    'range' => $dated ? $dates['since'].' to '.$dates['until'].' ('.$dates['timezone'].')' : null,
                    'note' => $breakdown ? 'Period totals. The API\'s breakdowns can add up to less than the account totals.' : null,
                ];
            });
        } catch (\Throwable $e) {
            Log::warning('ChatGPT Ads raw data failed: '.$e->getMessage());

            return response()->json(['data' => [], 'message' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    /** @return list<array<string, mixed>> */
    private function rawRows(OpenAiAdsService $ads, string $dataset, string $granularity, string $range): array
    {
        return match ($dataset) {
            'campaign', 'ad_group', 'ad' => $this->rawInsights($ads, $dataset, $granularity, $range),
            'country', 'device', 'platform', 'product' => $this->rawBreakdown($ads, $dataset, $granularity, $range),
            'account' => [$ads->adAccount()],
            'campaigns' => $ads->campaigns(),
            'ad_groups' => $this->rawAdGroups($ads),
            'ads' => $this->rawAds($ads),
            'custom_audiences' => $ads->paginate('custom_audiences'),
            'feeds' => $ads->paginate('feeds'),
            'feed_uploads' => (array) ($ads->get('feeds/uploads')['uploads'] ?? []),
            'audit_logs' => $ads->paginate('audit_logs', ['limit' => 100]),
            'conversions' => $this->rawConversions($ads, $range),
            'pixels' => $ads->paginate('conversions/pixels'),
            'event_settings' => $ads->paginate('conversions/event_settings'),
            'events' => $this->rawPixelEvents($ads),
        };
    }

    /** @return list<array<string, mixed>> */
    private function rawInsights(OpenAiAdsService $ads, string $level, string $granularity, string $range): array
    {
        $fields = ['campaign.id', 'campaign.name', 'campaign.status'];
        if ($level !== 'campaign') {
            array_push($fields, 'ad_group.id', 'ad_group.name', 'ad_group.status');
        }
        if ($level === 'ad') {
            array_push($fields, 'ad.id', 'ad.name', 'ad.status');
        }
        $metrics = ['impressions', 'clicks', 'spend', 'ctr', 'cpc', 'cpm',
            'conversions', 'cpa', 'post_click_cvr', 'order_created_attributed_sales', 'order_created_roas'];
        foreach ($metrics as $metric) {
            $fields[] = "{$level}.{$metric}";
        }

        return $this->insightRows($ads, $level, $granularity, $range, $fields);
    }

    /**
     * Delivery per campaign split by one extra dimension.
     *
     * @return list<array<string, mixed>>
     */
    private function rawBreakdown(OpenAiAdsService $ads, string $segment, string $granularity, string $range): array
    {
        $dimensions = [
            'country' => ['country.name'],
            'device' => ['device.type'],
            'platform' => ['platform'],
            'product' => ['product.feed_id', 'product.item_id', 'product.title'],
        ];
        $fields = array_merge(
            ['campaign.id', 'campaign.name'],
            $dimensions[$segment],
            // Segment metrics give the split; campaign.* metrics would repeat the campaign total on every row.
            ["{$segment}.impressions", "{$segment}.clicks", "{$segment}.spend"]
        );

        return $this->insightRows($ads, 'campaign', $granularity, $range, $fields, [
            'segments' => [$segment],
            'override_segment_group_order' => ['campaign', $segment],
        ]);
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>>
     */
    private function insightRows(OpenAiAdsService $ads, string $level, string $granularity, string $range, array $fields, array $extra = []): array
    {
        if ($granularity === 'daily') {
            array_unshift($fields, 'metadata.readable_time');
        }

        return $ads->paginate('ad_account/insights', $extra + [
            'aggregation_level' => $level,
            'time_granularity' => $granularity,
            'time_ranges' => [$range],
            'fields' => $fields,
            'limit' => 2000,
        ]);
    }

    /**
     * Ad groups don't carry their campaign, so they are listed campaign by campaign.
     *
     * @return list<array<string, mixed>>
     */
    private function rawAdGroups(OpenAiAdsService $ads): array
    {
        $rows = [];
        foreach ($ads->campaigns() as $campaign) {
            foreach ($ads->paginate('ad_groups', ['campaign_id' => $campaign['id'], 'limit' => 500]) as $group) {
                $rows[] = ['campaign_id' => $campaign['id'], 'campaign_name' => $campaign['name'] ?? null] + $group;
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function rawAds(OpenAiAdsService $ads): array
    {
        $rows = [];
        foreach ($this->rawAdGroups($ads) as $group) {
            $parent = [
                'campaign_id' => $group['campaign_id'],
                'campaign_name' => $group['campaign_name'],
                'ad_group_id' => $group['id'],
                'ad_group_name' => $group['name'] ?? null,
            ];
            foreach ($ads->paginate('ads', ['ad_group_id' => $group['id'], 'limit' => 500]) as $ad) {
                $rows[] = $parent + $ad;
            }
        }

        return $rows;
    }

    /**
     * The API only keeps a sample of the last 15 minutes of events; it is not a delivery log.
     *
     * @return list<array<string, mixed>>
     */
    private function rawPixelEvents(OpenAiAdsService $ads): array
    {
        $rows = [];
        foreach ($ads->paginate('conversions/pixels') as $pixel) {
            foreach ((array) ($ads->get('conversions/events', ['pid' => $pixel['pixel_id']])['data'] ?? []) as $event) {
                $rows[] = ['pixel_id' => $pixel['pixel_id']] + (array) $event;
            }
        }

        return $rows;
    }

    /**
     * Attributed conversions per campaign (period totals).
     *
     * @return list<array<string, mixed>>
     */
    private function rawConversions(OpenAiAdsService $ads, string $range): array
    {
        $names = array_column($ads->campaigns(), 'name', 'id');
        if ($names === []) {
            return [];
        }

        $res = $ads->post('conversions/insights', [
            'aggregation_level' => 'campaign',
            'entity_ids' => array_keys($names),
            'time_ranges' => [$range],
            'group_by_entity' => true,
            'time_granularity' => 'none',
            'include' => ['attributed_events'],
        ]);

        return array_map(
            fn ($row) => ['campaign_name' => $names[$row['entity_id'] ?? ''] ?? null] + (array) $row,
            (array) ($res['data'] ?? [])
        );
    }

    /**
     * Nested objects become parent_child columns; lists are shown as JSON.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function flattenRow(array $row, string $prefix = ''): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $out += $this->flattenRow($value, $prefix.$key.'_');
            } else {
                $out[$prefix.$key] = is_array($value) ? json_encode($value) : $value;
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{impressions:int, clicks:int, spend:float}>
     */
    private function productInsights(): array
    {
        $ads = app(OpenAiAdsService::class);
        if (! $ads->isConfigured()) {
            return [];
        }

        try {
            // Cached so a page refresh doesn't hit the API's 600/min limit; 10 minutes is fresh enough for L30.
            return Cache::remember('chatgpt_ads:product_insights:'.self::INSIGHT_DAYS, now()->addMinutes(10), fn () => $ads->productInsightsBySku(self::INSIGHT_DAYS));
        } catch (\Throwable $e) {
            Log::warning('ChatGPT Ads product insights failed: '.$e->getMessage());

            return [];
        }
    }
}
