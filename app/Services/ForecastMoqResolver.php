<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for the MOQ shown on every page.
 *
 * Mirrors exactly what /forecast.analysis shows in its MOQ column:
 *   1) forecast_analysis.approved_qty when it is set (not NULL / ''), taken from the same
 *      row Forecast picks when a SKU has several rows (prefer a stage, then an nr, then first);
 *   2) otherwise product_master.Values.moq.
 *
 * Do NOT read MOQ from to_order_analysis.approved_qty directly: that table can hold several
 * rows per SKU (some blank), so it can disagree with Forecast.
 */
class ForecastMoqResolver
{
    public static function normalizeSku(?string $sku): string
    {
        if ($sku === null || $sku === '') {
            return '';
        }
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\r", "\n", "\t"], ' ', $sku);
        $sku = strtoupper(trim($sku));
        $sku = preg_replace('/\s+/u', ' ', $sku);

        return trim($sku);
    }

    /**
     * @param  iterable<string|null>  $skus
     * @return array<string, int|float> normalized SKU => MOQ (only SKUs that have a MOQ > or = 0 value)
     */
    public static function forSkus(iterable $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $k = self::normalizeSku($sku === null ? null : (string) $sku);
            if ($k !== '') {
                $wanted[$k] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        // 1) forecast_analysis.approved_qty — same row selection as ForecastAnalysisController.
        $groups = [];
        foreach (DB::table('forecast_analysis')->get(['sku', 'approved_qty', 'nr', 'stage']) as $r) {
            $k = self::normalizeSku($r->sku ?? '');
            if ($k !== '' && isset($wanted[$k])) {
                $groups[$k][] = $r;
            }
        }
        $approvedBySku = [];
        foreach ($groups as $k => $rows) {
            $pick = null;
            foreach ($rows as $r) {
                if ($r->stage !== null && trim((string) $r->stage) !== '') {
                    $pick = $r;
                    break;
                }
            }
            if ($pick === null) {
                foreach ($rows as $r) {
                    if ($r->nr !== null && trim((string) $r->nr) !== '') {
                        $pick = $r;
                        break;
                    }
                }
            }
            $pick ??= $rows[0];
            if ($pick->approved_qty !== null && $pick->approved_qty !== '') {
                $approvedBySku[$k] = $pick->approved_qty;
            }
        }

        // 2) product_master.Values.moq fallback (only for SKUs without an approved qty).
        $needPm = array_values(array_diff(array_keys($wanted), array_keys($approvedBySku)));
        $pmMoqBySku = [];
        foreach (array_chunk($needPm, 450) as $chunk) {
            foreach (DB::table('product_master')->whereIn('sku', $chunk)->get(['sku', 'Values']) as $pm) {
                $values = json_decode($pm->Values ?? '{}', true);
                $raw = is_array($values) ? ($values['moq'] ?? null) : null;
                if ($raw === null || $raw === '' || ! is_numeric($raw)) {
                    continue;
                }
                $k = self::normalizeSku($pm->sku ?? '');
                if ($k !== '' && ! isset($pmMoqBySku[$k])) {
                    $pmMoqBySku[$k] = $raw;
                }
            }
        }

        $out = [];
        foreach (array_keys($wanted) as $k) {
            $raw = $approvedBySku[$k] ?? $pmMoqBySku[$k] ?? null;
            if ($raw !== null && is_numeric($raw)) {
                $out[$k] = (int) round((float) $raw);
            }
        }

        return $out;
    }
}
