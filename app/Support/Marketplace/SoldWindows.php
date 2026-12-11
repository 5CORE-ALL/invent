<?php

namespace App\Support\Marketplace;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

/**
 * Per-SKU sold quantities for rolling Pacific-day windows, used by the marketplace
 * analytics pages for the "L60 Sold", "L7 Sold" and "P L30" columns.
 *
 * Windows are calendar days in America/Los_Angeles that END today (same end as an
 * "L30" that includes today), so:
 *   L7  = today-6  .. today
 *   L30 = today-29 .. today
 *   L60 (prior 30 days) = today-59 .. today-30
 */
class SoldWindows
{
    public const TZ = 'America/Los_Angeles';

    /**
     * @return array{0: Carbon, 1: Carbon} Pacific start/end bounds.
     */
    public static function bounds(int $days, int $endOffsetDays = 0): array
    {
        $end = Carbon::now(self::TZ)->subDays(max(0, $endOffsetDays))->endOfDay();
        $start = $end->copy()->subDays(max(1, $days) - 1)->startOfDay();

        return [$start, $end];
    }

    /** Pacific bounds as UTC "Y-m-d H:i:s" strings (for UTC datetime columns). */
    public static function utcBounds(int $days, int $endOffsetDays = 0): array
    {
        [$s, $e] = self::bounds($days, $endOffsetDays);

        return [
            $s->copy()->timezone('UTC')->format('Y-m-d H:i:s'),
            $e->copy()->timezone('UTC')->format('Y-m-d H:i:s'),
        ];
    }

    /** Pacific bounds as plain "Y-m-d H:i:s" strings (for columns stored in Pacific / date-only). */
    public static function localBounds(int $days, int $endOffsetDays = 0): array
    {
        [$s, $e] = self::bounds($days, $endOffsetDays);

        return [$s->format('Y-m-d H:i:s'), $e->format('Y-m-d H:i:s')];
    }

    /** SKU key: upper-case, spaces / dashes / underscores removed (matches how pages fall back on SKU lookups). */
    public static function key(?string $sku): string
    {
        return str_replace([' ', '-', '_'], '', strtoupper(trim((string) $sku)));
    }

    /**
     * Run an already-filtered query and sum a quantity column per SKU key.
     *
     * @return array<string, int>
     */
    public static function sumBySku(Builder $query, string $skuColumn, string $qtyColumn): array
    {
        $out = [];
        foreach ($query->get([$skuColumn . ' as _sku', $qtyColumn . ' as _qty']) as $row) {
            $key = self::key($row->_sku ?? '');
            if ($key === '') {
                continue;
            }
            $qty = (int) ($row->_qty ?? 0);
            $out[$key] = ($out[$key] ?? 0) + ($qty >= 1 ? $qty : 1);
        }

        return $out;
    }

    /**
     * Mirakl channel (Macy's, Best Buy USA, ...) units per SKU for a window, from mirakl_daily_data.
     * The l30 / l60 import "periods" overlap, so lines are de-duplicated by (order, line).
     * Cancelled / refused lines are skipped.
     *
     * @return array<string, int>
     */
    public static function miraklBySku(string $channelName, int $days, int $endOffsetDays = 0): array
    {
        [$from, $to] = self::utcBounds($days, $endOffsetDays);

        $rows = \Illuminate\Support\Facades\DB::table('mirakl_daily_data')
            ->where('channel_name', $channelName)
            ->whereBetween('order_created_at', [$from, $to])
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw('UPPER(COALESCE(status, \'\'))'), ['CANCELED', 'CANCELLED', 'REFUSED', 'INCOMPLETE'])
            ->selectRaw('sku, MAX(quantity) as qty')
            ->groupBy('order_id', 'order_line_id', 'sku')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $key = self::key($row->sku);
            if ($key === '') {
                continue;
            }
            $qty = (int) ($row->qty ?? 0);
            $out[$key] = ($out[$key] ?? 0) + ($qty >= 1 ? $qty : 1);
        }

        return $out;
    }

    /** Look a product SKU up in a map built by sumBySku(). */
    public static function lookup(array $map, ?string $sku, ?string $altSku = null): int
    {
        foreach ([$sku, $altSku] as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }
            $k = self::key($candidate);
            if ($k !== '' && isset($map[$k])) {
                return (int) $map[$k];
            }
        }

        return 0;
    }
}
