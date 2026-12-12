<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * /depop/sheet is depop_sales_data. Fluf copies Shopify orders tagged "depop"
 * into that table, but those tags stopped after 2026-12-04 while the Depop
 * sales export (depop_ads_sheet_rows) still has the sales. Active Channel
 * yesterday reads the sheet, so those missing days showed $0.
 */
class DepopSheetSales
{
    private static bool $synced = false;

    /**
     * Add export sales that are not already on the sheet.
     * Same SKU and item price within two days counts as the same sale:
     * Fluf's order date and Depop's sale date can differ by a day, and the
     * buyer name is not the same in both places.
     */
    public static function ensureExportOnSheet(bool $force = false): void
    {
        if (self::$synced && ! $force) {
            return;
        }
        self::$synced = true;

        if (! Schema::hasTable('depop_ads_sheet_rows') || ! Schema::hasTable('depop_sales_data')) {
            return;
        }
        if (! Schema::hasColumn('depop_sales_data', 'source')) {
            return;
        }

        $pool = [];
        foreach (DB::table('depop_sales_data')->get(['sale_date', 'sku_code', 'item_price']) as $row) {
            $pool[self::saleKey($row->sku_code, $row->item_price)][] = self::ymd($row->sale_date);
        }

        $now = now();
        $inserts = [];
        foreach (DB::table('depop_ads_sheet_rows')->orderBy('id')->get() as $row) {
            $price = round((float) ($row->item_price ?? 0), 2);
            $refund = (float) ($row->refunded_to_buyer ?? 0);
            if ($price <= 0 || ($refund > 0 && $refund + 0.001 >= $price)) {
                continue;
            }
            $date = self::ymd($row->sale_date);
            $sku = trim((string) ($row->sku ?? ''));
            if ($date === '' || $sku === '') {
                continue;
            }
            $key = self::saleKey($sku, $price);
            if (self::consume($pool, $key, $date)) {
                continue;
            }

            $inserts[] = [
                'sale_date' => $date,
                'buyer' => self::clip($row->buyer, 255),
                'description' => $row->description !== null && $row->description !== '' ? (string) $row->description : null,
                'size' => self::clip($row->size, 255),
                'quantity' => 1,
                'item_price' => $price,
                'total' => round((float) ($row->total ?? $price), 2),
                'usps_cost' => $row->usps_cost !== null ? round((float) $row->usps_cost, 2) : null,
                'depop_fee' => $row->depop_fee !== null ? round((float) $row->depop_fee, 2) : null,
                'sku_code' => self::clip($sku, 255),
                'source' => 'export',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($inserts, 100) as $chunk) {
            DB::table('depop_sales_data')->insert($chunk);
        }
    }

    /**
     * When Fluf later delivers an order that the export already placed on the
     * sheet, attach the Shopify ids to that row instead of adding a second line.
     *
     * @param  array<string, mixed>  $shopify
     */
    public static function claimExportRow(string $sku, float $price, string $saleDate, array $shopify): bool
    {
        if (! Schema::hasTable('depop_sales_data') || ! Schema::hasColumn('depop_sales_data', 'source')) {
            return false;
        }
        $sku = trim($sku);
        $date = self::ymd($saleDate);
        if ($sku === '' || $date === '' || $price <= 0) {
            return false;
        }

        $rows = DB::table('depop_sales_data')
            ->where('source', 'export')
            ->whereNull('shopify_order_id')
            ->whereRaw('UPPER(TRIM(sku_code)) = ?', [strtoupper($sku)])
            ->whereBetween('item_price', [round($price, 2) - 0.02, round($price, 2) + 0.02])
            ->get(['id', 'sale_date']);

        $bestId = null;
        $bestDiff = 99;
        $target = strtotime($date);
        foreach ($rows as $row) {
            $diff = $target === false ? 99 : abs($target - strtotime(self::ymd($row->sale_date))) / 86400;
            if ($diff <= 2 && $diff < $bestDiff) {
                $bestDiff = $diff;
                $bestId = (int) $row->id;
            }
        }
        if ($bestId === null) {
            return false;
        }

        DB::table('depop_sales_data')->where('id', $bestId)->update($shopify + [
            'updated_at' => now(),
        ]);

        return true;
    }

    /**
     * @param  array<string, list<string>>  $pool
     */
    private static function consume(array &$pool, string $key, string $date): bool
    {
        if (empty($pool[$key])) {
            return false;
        }
        $target = strtotime($date);
        foreach ($pool[$key] as $i => $existing) {
            if ($existing === '' || $target === false || abs($target - strtotime($existing)) > 2 * 86400) {
                continue;
            }
            unset($pool[$key][$i]);
            $pool[$key] = array_values($pool[$key]);

            return true;
        }

        return false;
    }

    private static function saleKey(mixed $sku, mixed $price): string
    {
        return strtoupper(trim((string) $sku)).'|'.number_format((float) $price, 2, '.', '');
    }

    private static function ymd(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        return substr($value, 0, 10);
    }

    private static function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
