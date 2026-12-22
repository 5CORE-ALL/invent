<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campaign-level GMV Max numbers (same columns as the Ads Manager export:
 * campaign, budget, cost, SKU orders, cost per order, gross revenue, ROI).
 * Filled by the GitHub Actions job through TikTokGmvMaxIngestController::campaigns().
 */
class TikTokGmvMaxCampaignStore
{
    public const TABLE = 'tiktok_gmv_max_campaigns';

    /** LT = lifetime (every day since the first campaign), shown as the "Lifetime" columns on /tiktok-dashboard. */
    public const RANGES = ['L30', 'L7', 'L1', 'LT'];

    public const SYNC_TABLE = 'tiktok_gmv_max_range_syncs';

    public static function ensureTable(): void
    {
        static::ensureSyncTable();
        if (Schema::hasTable(static::TABLE)) {
            if (! Schema::hasColumn(static::TABLE, 'item_group_ids')) {
                Schema::table(static::TABLE, function ($t) {
                    $t->mediumText('item_group_ids')->nullable();
                });
            }
            if (! Schema::hasColumn(static::TABLE, 'growth_investment')) {
                Schema::table(static::TABLE, function ($t) {
                    $t->decimal('growth_investment', 14, 2)->nullable();
                });
            }
            if (! Schema::hasColumn(static::TABLE, 'active_upgrades')) {
                Schema::table(static::TABLE, function ($t) {
                    $t->unsignedInteger('active_upgrades')->nullable();
                });
            }

            return;
        }
        Schema::create(static::TABLE, function ($t) {
            $t->id();
            $t->string('campaign_id', 40);
            $t->string('report_range', 8);
            $t->string('campaign_name')->nullable();
            $t->string('promotion_type', 40)->nullable();
            $t->string('status', 40)->nullable();
            $t->decimal('budget', 14, 2)->nullable();
            $t->decimal('cost', 14, 2)->default(0);
            $t->decimal('growth_investment', 14, 2)->nullable();
            $t->unsignedInteger('active_upgrades')->nullable();
            $t->unsignedInteger('sku_orders')->default(0);
            $t->decimal('cost_per_order', 14, 2)->nullable();
            $t->decimal('gross_revenue', 14, 2)->default(0);
            $t->decimal('roi', 10, 2)->nullable();
            $t->string('currency', 8)->default('USD');
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->mediumText('item_group_ids')->nullable();
            $t->timestamp('fetched_at')->nullable();
            $t->timestamps();
            $t->unique(['campaign_id', 'report_range']);
            $t->index('report_range');
        });
    }

    /**
     * Replace every row of one range with the freshly uploaded campaigns.
     *
     * @param  list<array<string, mixed>>  $campaigns
     */
    public static function replaceRange(string $range, ?string $start, ?string $end, array $campaigns): int
    {
        static::ensureTable();
        $now = now();
        $rows = [];
        foreach ($campaigns as $c) {
            $id = trim((string) ($c['campaign_id'] ?? ''));
            if ($id === '' || ! preg_match('/^\d{5,25}$/', $id)) {
                continue;
            }
            $cost = round((float) ($c['cost'] ?? 0), 2);
            $orders = (int) round((float) ($c['orders'] ?? 0));
            $revenue = round((float) ($c['gross_revenue'] ?? 0), 2);
            $roi = isset($c['roi']) && $c['roi'] !== '' && $c['roi'] !== null
                ? round((float) $c['roi'], 2)
                : ($cost > 0 ? round($revenue / $cost, 2) : null);
            $rows[$id] = [
                'campaign_id' => $id,
                'report_range' => $range,
                'campaign_name' => isset($c['campaign_name']) ? mb_substr((string) $c['campaign_name'], 0, 250) : null,
                'promotion_type' => isset($c['promotion_type']) ? mb_substr((string) $c['promotion_type'], 0, 40) : null,
                'status' => isset($c['status']) ? mb_substr((string) $c['status'], 0, 40) : null,
                'budget' => isset($c['budget']) && $c['budget'] !== '' && $c['budget'] !== null ? round((float) $c['budget'], 2) : null,
                'cost' => $cost,
                'growth_investment' => isset($c['growth_investment']) && $c['growth_investment'] !== '' ? round((float) $c['growth_investment'], 2) : null,
                'active_upgrades' => isset($c['active_upgrades']) && $c['active_upgrades'] !== '' ? (int) $c['active_upgrades'] : null,
                'sku_orders' => $orders,
                'cost_per_order' => $orders > 0 ? round($cost / $orders, 2) : null,
                'gross_revenue' => $revenue,
                'roi' => $roi,
                'currency' => 'USD',
                'item_group_ids' => static::encodeIds($c['item_group_ids'] ?? null),
                'period_start' => $start,
                'period_end' => $end,
                'fetched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($range, $start, $end, $rows, $now) {
            DB::table(static::TABLE)->where('report_range', $range)->delete();
            foreach (array_chunk(array_values($rows), 200) as $chunk) {
                DB::table(static::TABLE)->insert($chunk);
            }
            static::markRangeSynced($range, $start, $end, count($rows), $now);
        });

        return count($rows);
    }

    /**
     * True when this range has campaign rows, or a completed sync that stored none
     * (every campaign had $0 spend and 0 orders). A missing L7/L1 range is not $0:
     * that happens when an empty upload wiped the previous rows.
     */
    public static function rangeWasSynced(string $range): bool
    {
        static::ensureTable();
        if (static::rows($range) !== []) {
            return true;
        }
        if (! Schema::hasTable(static::SYNC_TABLE)) {
            return false;
        }

        return DB::table(static::SYNC_TABLE)
            ->where('store', static::TABLE)
            ->where('report_range', $range)
            ->exists();
    }

    public static function rangeCost(string $range): float
    {
        $spend = 0.0;
        foreach (static::rows($range) as $campaign) {
            $spend += (float) ($campaign['cost'] ?? 0);
        }

        return round($spend, 2);
    }

    protected static function ensureSyncTable(): void
    {
        if (Schema::hasTable(static::SYNC_TABLE)) {
            return;
        }
        Schema::create(static::SYNC_TABLE, function ($t) {
            $t->id();
            $t->string('store', 64);
            $t->string('report_range', 8);
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->unsignedInteger('campaign_count')->default(0);
            $t->timestamp('fetched_at')->nullable();
            $t->timestamps();
            $t->unique(['store', 'report_range']);
        });
    }

    protected static function markRangeSynced(string $range, ?string $start, ?string $end, int $count, $now): void
    {
        static::ensureSyncTable();
        DB::table(static::SYNC_TABLE)->updateOrInsert(
            ['store' => static::TABLE, 'report_range' => $range],
            [
                'period_start' => $start,
                'period_end' => $end,
                'campaign_count' => $count,
                'fetched_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    /**
     * @param  mixed  $ids
     */
    protected static function encodeIds($ids): ?string
    {
        if (! is_array($ids)) {
            return null;
        }
        $clean = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id !== '' && preg_match('/^\d{5,25}$/', $id)) {
                $clean[$id] = $id;
            }
        }

        return $clean ? json_encode(array_values($clean)) : null;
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
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }
}
