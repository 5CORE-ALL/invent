<?php

namespace App\Services;

use App\Models\ChannelMasterCalculatedData;
use App\Models\TiktokOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rolling history of every summary badge on /tiktok-dashboard.
 *
 * TikTok only stores the current L1 / L7 / L30 report (each sync replaces the last one), so there is
 * no history to read back. This class computes the same tile values the page shows, once per day,
 * and keeps them in `tiktok_dashboard_badge_snapshots` (one row per day / card / metric).
 *
 * Cards: y = Yesterday (L1), e = L30 Enabled, a = L30 All, p = Projected (L7 ÷ 7 × 30).
 * The formulas mirror agg() / render() in resources/views/campaign/tiktok/tiktok_dashboard.blade.php.
 */
class TikTokDashboardBadges
{
    public const TABLE = 'tiktok_dashboard_badge_snapshots';

    /** card => metrics saved for it */
    public const CARDS = [
        'y' => ['bgt', 'cvr', 'acos', 'ctr', 'impr', 'clicks', 'sold', 'sales', 'spend', 'cps'],
        'e' => ['active', 'bgt', 'impr', 'clicks', 'spend', 'sales', 'sold', 'acos', 'ctr', 'cvr', 'cps'],
        'a' => ['n', 'active', 'impr', 'clicks', 'spend', 'sales', 'sold', 'acos', 'ctr', 'cvr', 'cps', 'bgt', 'ads_pct'],
        'p' => ['bgt', 'cvr', 'acos', 'ctr', 'impr', 'clicks', 'sold', 'sales', 'spend', 'cps'],
    ];

    public static function ensureTable(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::create(self::TABLE, function ($t) {
            $t->id();
            $t->date('snapshot_date')->index();
            $t->string('card', 2);
            $t->string('metric', 12);
            $t->decimal('value', 20, 4)->nullable();
            $t->timestamps();
            $t->unique(['snapshot_date', 'card', 'metric'], 'tt_dash_badge_day_uq');
        });
    }

    /** @return array<string, float|int|null> */
    private static function agg(array $rows, array $creativeTotals): array
    {
        $a = ['n' => count($rows), 'active' => 0, 'bgt' => 0.0, 'spend' => 0.0, 'sales' => 0.0, 'sold' => 0.0,
              'impr' => 0.0, 'clicks' => 0.0, 'cOrders' => 0.0];
        foreach ($rows as $r) {
            if (strtoupper((string) ($r['status'] ?? '')) === 'ENABLE') {
                $a['active']++;
                $a['bgt'] += (float) ($r['budget'] ?? 0);
            }
            $t = $creativeTotals[(string) ($r['campaign_id'] ?? '')] ?? null;
            $a['spend'] += (float) ($r['cost'] ?? 0);
            $a['sales'] += (float) ($r['gross_revenue'] ?? 0);
            $a['sold'] += (float) ($r['sku_orders'] ?? 0);
            $a['impr'] += (float) ($t['impressions'] ?? 0);
            $a['clicks'] += (float) ($t['clicks'] ?? 0);
            $a['cOrders'] += (float) ($t['orders'] ?? 0);
        }
        $a['acos'] = $a['sales'] > 0 ? $a['spend'] / $a['sales'] * 100 : null;
        $a['ctr'] = $a['impr'] > 0 ? $a['clicks'] / $a['impr'] * 100 : null;
        $a['cvr'] = $a['clicks'] > 0 ? $a['cOrders'] / $a['clicks'] * 100 : null;
        $a['cps'] = $a['sold'] > 0 ? $a['spend'] / $a['sold'] : null;

        return $a;
    }

    private static function safeTotals(string $range): array
    {
        try {
            return TikTokGmvMaxCreativeStore::totalsByCampaign($range);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Shared with TikTok 1 NPFT. Unlike ACOS, Ads% uses all shop sales, not just ad revenue. */
    public static function channelAdsPct(?array $campaigns = null): ?float
    {
        $campaigns ??= TikTokGmvMaxCampaignStore::rows('L30');
        if ($campaigns !== []) {
            $sales = round(TiktokOrder::salesAmountBetween(...TiktokOrder::californiaDaysWindow(30)));
            if ($sales > 0) {
                $spend = round(array_sum(array_column($campaigns, 'cost')), 2);

                return round($spend / $sales * 100, 2);
            }
        }

        if (Schema::hasTable('channel_master_calculated_data')) {
            $pct = ChannelMasterCalculatedData::query()
                ->whereIn(DB::raw("LOWER(REPLACE(TRIM(channel), ' ', ''))"), ['tiktokshop', 'tiktok'])
                ->value('ads_percentage');
            if (is_numeric($pct) && $pct > 0) {
                return round((float) $pct, 2);
            }
        }

        return null;
    }

    /**
     * Current value of every badge.
     *
     * @return array<string, array<string, float|null>>  card => metric => value
     */
    public static function compute(): array
    {
        $l1 = TikTokGmvMaxCampaignStore::rows('L1');
        $l7 = TikTokGmvMaxCampaignStore::rows('L7');
        $l30 = TikTokGmvMaxCampaignStore::rows('L30');
        $t1 = self::safeTotals('L1');
        $t7 = self::safeTotals('L7');
        $t30 = self::safeTotals('L30');

        $y = self::agg($l1, $t1);
        $a = self::agg($l30, $t30);
        $a['ads_pct'] = self::channelAdsPct($l30);
        $e = self::agg(array_values(array_filter($l30, fn ($r) => strtoupper((string) ($r['status'] ?? '')) === 'ENABLE')), $t30);
        $w = self::agg($l7, $t7);
        $k = 30 / 7;
        $p = $w;
        foreach (['spend', 'sales', 'sold', 'impr', 'clicks'] as $f) {
            $p[$f] = $w[$f] * $k;
        }
        $p['bgt'] = $w['bgt'] * 30;

        // Count tile of the Enabled card = number of enabled campaigns with spend (e.n).
        $e['active'] = $e['n'];

        $src = ['y' => $y, 'e' => $e, 'a' => $a, 'p' => $p];
        $out = [];
        foreach (self::CARDS as $card => $metrics) {
            foreach ($metrics as $m) {
                $v = $src[$card][$m] ?? null;
                $out[$card][$m] = $v === null ? null : round((float) $v, 4);
            }
        }

        return $out;
    }

    /**
     * The day the current data belongs to: the last day of the synced L30 window (TikTok ad account
     * timezone). History is keyed by this, not by the clock, so two history points never show the
     * same sync window and a window is never saved under the previous day. Today when nothing is synced.
     */
    public static function dataDate(): string
    {
        $end = null;
        if (Schema::hasTable(TikTokGmvMaxCampaignStore::SYNC_TABLE)) {
            $end = DB::table(TikTokGmvMaxCampaignStore::SYNC_TABLE)
                ->where('store', TikTokGmvMaxCampaignStore::TABLE)
                ->where('report_range', 'L30')
                ->value('period_end');
        }

        return $end ? substr((string) $end, 0, 10) : now()->toDateString();
    }

    /** True while the L30 data was synced in the last 24 hours (the job runs several times a day). */
    public static function isFresh(): bool
    {
        if (! Schema::hasTable(TikTokGmvMaxCampaignStore::SYNC_TABLE)) {
            return false;
        }

        return DB::table(TikTokGmvMaxCampaignStore::SYNC_TABLE)
            ->where('store', TikTokGmvMaxCampaignStore::TABLE)
            ->where('report_range', 'L30')
            ->where('fetched_at', '>=', now()->subHours(24))
            ->exists();
    }

    /** Upsert the values of the current data day (the last write of that day wins). Returns the values saved. */
    public static function snapshot(?array $values = null): array
    {
        self::ensureTable();
        $values ??= self::compute();
        $day = self::dataDate();
        $now = now();
        $rows = [];
        foreach ($values as $card => $metrics) {
            foreach ($metrics as $m => $v) {
                $rows[] = ['snapshot_date' => $day, 'card' => $card, 'metric' => $m, 'value' => $v,
                           'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table(self::TABLE)->upsert($rows, ['snapshot_date', 'card', 'metric'], ['value', 'updated_at']);

        return $values;
    }

    /**
     * The newest value of every badge BEFORE the current data day (what the dot compares against).
     *
     * @return array{date: ?string, values: array<string, array<string, float|null>>}
     */
    public static function previous(): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['date' => null, 'values' => []];
        }
        $date = DB::table(self::TABLE)->where('snapshot_date', '<', self::dataDate())->max('snapshot_date');
        if (! $date) {
            return ['date' => null, 'values' => []];
        }
        $out = [];
        foreach (DB::table(self::TABLE)->where('snapshot_date', $date)->get(['card', 'metric', 'value']) as $r) {
            $out[$r->card][$r->metric] = $r->value === null ? null : (float) $r->value;
        }

        return ['date' => (string) $date, 'values' => $out];
    }

    /**
     * Daily series of one badge. $days = 0 means everything saved.
     *
     * @return list<array{date: string, full_date: string, value: float|null}>
     */
    public static function series(string $card, string $metric, int $days): array
    {
        if (! Schema::hasTable(self::TABLE) || ! in_array($metric, self::CARDS[$card] ?? [], true)) {
            return [];
        }
        $q = DB::table(self::TABLE)->where('card', $card)->where('metric', $metric)->whereNotNull('value')
            ->orderBy('snapshot_date');
        if ($days > 0) {
            $q->where('snapshot_date', '>=', now()->subDays($days - 1)->toDateString());
        }

        return $q->get(['snapshot_date', 'value'])->map(fn ($r) => [
            'date' => date('M j', strtotime((string) $r->snapshot_date)),
            'full_date' => (string) $r->snapshot_date,
            'value' => (float) $r->value,
        ])->all();
    }

    public static function prune(int $keepDays = 1100): int
    {
        if (! Schema::hasTable(self::TABLE)) {
            return 0;
        }

        return DB::table(self::TABLE)->where('snapshot_date', '<', now()->subDays(max(60, $keepDays))->toDateString())->delete();
    }
}
