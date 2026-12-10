<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creative (video / TikTok post) level GMV Max numbers, like the Creatives tab in
 * TikTok Seller Center > Ads dashboard. Filled by the GitHub Actions job
 * (.github/workflows/tiktok-gmv-max-creatives-sync.yml) through
 * TikTokGmvMaxIngestController::creatives().
 *
 * The job forwards TikTok's raw `dimensions` / `metrics` objects; this class maps the
 * known keys (with a few aliases) and keeps the full raw payload in `raw_json`.
 */
class TikTokGmvMaxCreativeStore
{
    public const TABLE = 'tiktok_gmv_max_creatives';

    public const RANGES = ['L30', 'L7', 'L1'];

    public static function ensureTable(): void
    {
        if (Schema::hasTable(static::TABLE)) {
            return;
        }
        Schema::create(static::TABLE, function ($t) {
            $t->id();
            $t->string('report_range', 8);
            $t->string('campaign_id', 40)->default('');
            $t->string('item_id', 40);
            $t->string('item_group_id', 40)->nullable();
            $t->text('title')->nullable();
            $t->string('tt_account', 120)->nullable();
            $t->string('content_type', 40)->nullable();
            $t->string('status', 60)->nullable();
            $t->decimal('cost', 14, 2)->default(0);
            $t->unsignedInteger('sku_orders')->default(0);
            $t->decimal('cost_per_order', 14, 2)->nullable();
            $t->decimal('gross_revenue', 14, 2)->default(0);
            $t->decimal('roi', 10, 2)->nullable();
            $t->unsignedBigInteger('impressions')->nullable();
            $t->unsignedBigInteger('clicks')->nullable();
            $t->decimal('click_rate', 8, 2)->nullable();
            $t->decimal('conversion_rate', 8, 2)->nullable();
            $t->decimal('view_rate_2s', 8, 2)->nullable();
            $t->decimal('view_rate_6s', 8, 2)->nullable();
            $t->decimal('view_rate_25', 8, 2)->nullable();
            $t->decimal('view_rate_50', 8, 2)->nullable();
            $t->decimal('view_rate_75', 8, 2)->nullable();
            $t->decimal('view_rate_100', 8, 2)->nullable();
            $t->string('currency', 8)->default('USD');
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->mediumText('raw_json')->nullable();
            $t->timestamp('fetched_at')->nullable();
            $t->timestamps();
            $t->unique(['report_range', 'campaign_id', 'item_id'], 'tt_creatives_range_camp_item');
            $t->index('report_range');
        });
    }

    /**
     * Replace every row of one range with the freshly uploaded creatives.
     *
     * @param  list<array<string, mixed>>  $rows  TikTok report rows: ['dimensions' => [...], 'metrics' => [...]]
     */
    public static function replaceRange(string $range, ?string $start, ?string $end, array $rows): int
    {
        static::ensureTable();
        $now = now();
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $dims = is_array($row['dimensions'] ?? null) ? $row['dimensions'] : [];
            $mets = is_array($row['metrics'] ?? null) ? $row['metrics'] : [];

            $itemId = trim((string) static::pick([$dims, $mets], ['item_id', 'video_id']));
            // TikTok reports orders that are not tied to a video (product card / shop tab) under a negative
            // item_id, one per product. They are real campaign orders, so keep them (shown as "Product card").
            if ($itemId === '' || ! preg_match('/^-?\d{1,25}$/', $itemId)) {
                continue;
            }
            $campaignId = trim((string) static::pick([$dims, $mets], ['campaign_id']));
            if ($campaignId !== '' && ! preg_match('/^\d{5,25}$/', $campaignId)) {
                $campaignId = '';
            }
            $groupId = trim((string) static::pick([$dims, $mets], ['item_group_id']));

            $cost = round((float) static::num(static::pick([$mets], ['cost', 'gmv_max_cost', 'net_cost'])), 2);
            $orders = (int) round((float) static::num(static::pick([$mets], ['orders', 'gmv_max_orders', 'sku_orders'])));
            $revenue = round((float) static::num(static::pick([$mets], ['gross_revenue', 'gmv_max_gross_revenue'])), 2);
            $roi = static::num(static::pick([$mets], ['roi', 'gmv_max_roi']));
            $costPerOrder = static::num(static::pick([$mets], ['cost_per_order']));

            $key = $campaignId.'|'.$itemId;
            $new = [
                'report_range' => $range,
                'campaign_id' => $campaignId,
                'item_id' => $itemId,
                'item_group_id' => ($groupId !== '' && preg_match('/^\d{5,25}$/', $groupId)) ? $groupId : null,
                'title' => static::str(static::pick([$mets, $dims], ['title', 'video_title', 'item_title']), 2000),
                'tt_account' => static::str(static::pick([$mets, $dims], ['tt_account_name', 'tt_account', 'identity_name']), 120),
                'content_type' => $itemId[0] === '-'
                    ? 'Product card'
                    : static::str(static::pick([$mets, $dims], ['shop_content_type', 'creative_type', 'content_type']), 40),
                'status' => static::str(static::pick([$mets, $dims], ['creative_delivery_status', 'delivery_status', 'status']), 60),
                'cost' => $cost,
                'sku_orders' => $orders,
                'cost_per_order' => $costPerOrder !== null ? round($costPerOrder, 2) : ($orders > 0 ? round($cost / $orders, 2) : null),
                'gross_revenue' => $revenue,
                'roi' => $roi !== null ? round($roi, 2) : ($cost > 0 ? round($revenue / $cost, 2) : null),
                'impressions' => static::int(static::pick([$mets], ['product_impressions', 'impressions'])),
                'clicks' => static::int(static::pick([$mets], ['product_clicks', 'clicks'])),
                'click_rate' => static::rate(static::pick([$mets], ['product_click_rate', 'ad_click_rate', 'ctr'])),
                'conversion_rate' => static::rate(static::pick([$mets], ['ad_conversion_rate', 'conversion_rate', 'cvr'])),
                'view_rate_2s' => static::rate(static::pick([$mets], ['ad_video_view_rate_2s', 'video_view_rate_2s', 'ad_2s_video_view_rate'])),
                'view_rate_6s' => static::rate(static::pick([$mets], ['ad_video_view_rate_6s', 'video_view_rate_6s', 'ad_6s_video_view_rate'])),
                'view_rate_25' => static::rate(static::pick([$mets], ['ad_video_view_rate_p25', 'video_view_rate_p25', 'ad_video_view_rate_25'])),
                'view_rate_50' => static::rate(static::pick([$mets], ['ad_video_view_rate_p50', 'video_view_rate_p50', 'ad_video_view_rate_50'])),
                'view_rate_75' => static::rate(static::pick([$mets], ['ad_video_view_rate_p75', 'video_view_rate_p75', 'ad_video_view_rate_75'])),
                'view_rate_100' => static::rate(static::pick([$mets], ['ad_video_view_rate_p100', 'video_view_rate_p100', 'ad_video_view_rate_100'])),
                'currency' => 'USD',
                'period_start' => $start,
                'period_end' => $end,
                'raw_json' => mb_substr((string) json_encode(['dimensions' => $dims, 'metrics' => $mets], JSON_UNESCAPED_UNICODE), 0, 16000000),
                'fetched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            // The report returns the same video once per product; add those rows together.
            $out[$key] = isset($out[$key]) ? static::merge($out[$key], $new) : $new;
        }

        DB::transaction(function () use ($range, $out) {
            DB::table(static::TABLE)->where('report_range', $range)->delete();
            foreach (array_chunk(array_values($out), 100) as $chunk) {
                DB::table(static::TABLE)->insert($chunk);
            }
        });

        return count($out);
    }

    /**
     * Add two rows of the same video (e.g. same video under two products): sums for the
     * additive numbers, rates recalculated from the totals (view rates weighted by impressions).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function merge(array $a, array $b): array
    {
        $out = $a;
        $out['cost'] = round((float) $a['cost'] + (float) $b['cost'], 2);
        $out['sku_orders'] = (int) $a['sku_orders'] + (int) $b['sku_orders'];
        $out['gross_revenue'] = round((float) $a['gross_revenue'] + (float) $b['gross_revenue'], 2);
        $hasImp = $a['impressions'] !== null || $b['impressions'] !== null;
        $hasClk = $a['clicks'] !== null || $b['clicks'] !== null;
        $out['impressions'] = $hasImp ? (int) $a['impressions'] + (int) $b['impressions'] : null;
        $out['clicks'] = $hasClk ? (int) $a['clicks'] + (int) $b['clicks'] : null;
        $out['cost_per_order'] = $out['sku_orders'] > 0 ? round($out['cost'] / $out['sku_orders'], 2) : null;
        $out['roi'] = $out['cost'] > 0 ? round($out['gross_revenue'] / $out['cost'], 2) : null;
        $out['click_rate'] = ($out['impressions'] ?? 0) > 0 && $out['clicks'] !== null
            ? round($out['clicks'] / $out['impressions'] * 100, 2)
            : $a['click_rate'];
        $out['conversion_rate'] = ($out['clicks'] ?? 0) > 0
            ? round($out['sku_orders'] / $out['clicks'] * 100, 2)
            : $a['conversion_rate'];
        $wa = (int) $a['impressions'];
        $wb = (int) $b['impressions'];
        foreach (['view_rate_2s', 'view_rate_6s', 'view_rate_25', 'view_rate_50', 'view_rate_75', 'view_rate_100'] as $f) {
            if ($a[$f] === null || $b[$f] === null) {
                $out[$f] = $a[$f] ?? $b[$f];
            } elseif ($wa + $wb > 0) {
                $out[$f] = round(((float) $a[$f] * $wa + (float) $b[$f] * $wb) / ($wa + $wb), 2);
            } else {
                $out[$f] = round(((float) $a[$f] + (float) $b[$f]) / 2, 2);
            }
        }
        $out['status'] = $a['status'] ?? $b['status'];
        $out['item_group_id'] = null;

        return $out;
    }

    /**
     * Impressions / clicks summed over a campaign's creatives, keyed by campaign_id.
     *
     * @return array<string, array{impressions: int, clicks: int, orders: int}>
     */
    public static function totalsByCampaign(string $range): array
    {
        if (! Schema::hasTable(static::TABLE)) {
            return [];
        }

        $out = [];
        $rows = DB::table(static::TABLE)
            ->where('report_range', $range)
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id, COALESCE(SUM(impressions), 0) AS impressions, COALESCE(SUM(clicks), 0) AS clicks, COALESCE(SUM(sku_orders), 0) AS orders')
            ->get();
        foreach ($rows as $r) {
            $out[(string) $r->campaign_id] = [
                'impressions' => (int) $r->impressions,
                'clicks' => (int) $r->clicks,
                'orders' => (int) $r->orders,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function rows(string $range): array
    {
        if (! Schema::hasTable(static::TABLE)) {
            return [];
        }

        return DB::table(static::TABLE)
            ->where('report_range', $range)
            ->select([
                'campaign_id', 'item_id', 'item_group_id', 'title', 'tt_account', 'content_type', 'status',
                'cost', 'sku_orders', 'cost_per_order', 'gross_revenue', 'roi', 'impressions', 'clicks',
                'click_rate', 'conversion_rate', 'view_rate_2s', 'view_rate_6s', 'view_rate_25', 'view_rate_50',
                'view_rate_75', 'view_rate_100', 'currency', 'period_start', 'period_end', 'fetched_at',
            ])
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * First non-empty value for any of $keys across the given arrays.
     *
     * @param  list<array<string, mixed>>  $sources
     * @param  list<string>  $keys
     * @return mixed
     */
    private static function pick(array $sources, array $keys)
    {
        foreach ($sources as $src) {
            foreach ($keys as $k) {
                if (array_key_exists($k, $src) && $src[$k] !== null && $src[$k] !== '') {
                    return $src[$k];
                }
            }
        }

        return null;
    }

    /**
     * Numbers arrive as "12.5", 12.5, "3.36%", or {"amount": "12.5", "currency": "USD"}.
     *
     * @param  mixed  $v
     */
    private static function num($v): ?float
    {
        if (is_array($v)) {
            $v = $v['amount'] ?? $v['value'] ?? null;
        }
        if ($v === null || $v === '') {
            return null;
        }
        $v = str_replace([',', '%', '$'], '', (string) $v);

        return is_numeric($v) ? (float) $v : null;
    }

    /**
     * @param  mixed  $v
     */
    private static function int($v): ?int
    {
        $n = static::num($v);

        return $n === null ? null : (int) round($n);
    }

    /**
     * Rates are stored as percent numbers (3.36 means 3.36%).
     *
     * @param  mixed  $v
     */
    private static function rate($v): ?float
    {
        $n = static::num($v);

        return $n === null ? null : round($n, 2);
    }

    /**
     * @param  mixed  $v
     */
    private static function str($v, int $max): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }
}
