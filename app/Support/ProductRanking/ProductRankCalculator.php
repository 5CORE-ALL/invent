<?php

namespace App\Support\ProductRanking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rank used by Product Ranking, Forecast Analysis, and ATE.
 * Rank 1 is the child SKU with the highest points. Tied points share a rank.
 */
class ProductRankCalculator
{
    private const COLUMNS = ['INV', 'L30', 'DIL', 'return_rate', 'days_cover', 'monthly_sale', 'msl', 'MOQ', 'rating', 'TAT', 'avg_nroi_pct', 'avg_npft_pct'];

    /**
     * @param  list<array<string, mixed>|object>  $rows
     * @param  list<array{column: string, min: float|null, max: float|null, points: float}>|null  $rules
     * @return array<string, string> uppercase SKU => rank, blank when the SKU is not ranked
     */
    public static function ranksForRows(array $rows, ?array $rules = null): array
    {
        $rules = $rules ?? self::savedRules();
        $scoring = false;
        foreach ($rules as $rule) {
            if (self::bound($rule['min'] ?? null) !== null || self::bound($rule['max'] ?? null) !== null) {
                $scoring = true;
                break;
            }
        }

        $scored = [];
        $ranks = [];
        foreach ($rows as $row) {
            if (! is_array($row) && ! is_object($row)) {
                continue;
            }
            $sku = strtoupper(trim((string) self::value($row, 'SKU')));
            if ($sku === '') {
                continue;
            }
            if (self::isParent($row, $sku)) {
                $ranks[$sku] = '';
                continue;
            }
            $points = 0.0;
            foreach ($rules as $rule) {
                if (self::matches($row, $rule)) {
                    $points += self::points($rule);
                }
            }
            $scored[] = ['sku' => $sku, 'points' => round($points, 3)];
        }

        usort($scored, function (array $a, array $b) {
            if ($b['points'] !== $a['points']) {
                return $b['points'] <=> $a['points'];
            }

            return strcmp($a['sku'], $b['sku']);
        });

        $rank = 0;
        $lastPoints = null;
        $seen = 0;
        foreach ($scored as $item) {
            $seen++;
            if (! $scoring) {
                $ranks[$item['sku']] = '';
                continue;
            }
            if ($lastPoints === null || $item['points'] !== $lastPoints) {
                $rank = $seen;
                $lastPoints = $item['points'];
            }
            $ranks[$item['sku']] = (string) $rank;
        }

        return $ranks;
    }

    /**
     * @return list<array{column: string, min: float|null, max: float|null, points: float}>
     */
    public static function savedRules(): array
    {
        if (! Schema::hasTable('product_ranking_rule_settings')) {
            return [];
        }

        $row = DB::table('product_ranking_rule_settings')->orderBy('id')->first();
        if (! $row || $row->rules === null || $row->rules === '') {
            return [];
        }

        $decoded = is_array($row->rules) ? $row->rules : json_decode((string) $row->rules, true);
        if (! is_array($decoded)) {
            return [];
        }

        $hidden = [];
        foreach ((array) ($decoded['hiddenColumns'] ?? []) as $column) {
            $column = trim((string) $column);
            if (in_array($column, self::COLUMNS, true)) {
                $hidden[] = $column;
            }
        }

        $raw = array_is_list($decoded) ? $decoded : ($decoded['rules'] ?? []);
        if (! is_array($raw)) {
            return [];
        }

        $rules = [];
        foreach ($raw as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $column = trim((string) ($rule['column'] ?? ''));
            if (! in_array($column, self::COLUMNS, true) || in_array($column, $hidden, true)) {
                continue;
            }
            $min = self::bound($rule['min'] ?? null);
            $max = self::bound($rule['max'] ?? null);
            if ($min === null && $max === null) {
                continue;
            }
            if ($min !== null && $max !== null && $max < $min) {
                [$min, $max] = [$max, $min];
            }
            $points = $rule['points'] ?? 1;
            $rules[] = [
                'column' => $column,
                'min' => $min,
                'max' => $max,
                'points' => is_numeric($points) ? (float) $points : 1.0,
            ];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>|object  $row
     * @param  array{column?: string, min?: mixed, max?: mixed}  $rule
     */
    private static function matches(array|object $row, array $rule): bool
    {
        $min = self::bound($rule['min'] ?? null);
        $max = self::bound($rule['max'] ?? null);
        if ($min === null && $max === null) {
            return false;
        }
        $value = self::rankingValue($row, (string) ($rule['column'] ?? ''));
        if ($value === null || ! is_finite($value)) {
            return false;
        }
        if ($min !== null && $value < $min) {
            return false;
        }
        if ($max !== null && $value > $max) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>|object  $row
     */
    private static function rankingValue(array|object $row, string $key): ?float
    {
        if ($key === 'INV' || $key === 'L30') {
            return self::number(self::value($row, $key));
        }
        if ($key === 'msl') {
            $msl = self::number(self::value($row, 'msl'));

            return $msl === null ? null : (float) round($msl);
        }
        if ($key === 'return_rate' || $key === 'rating' || $key === 'avg_nroi_pct' || $key === 'avg_npft_pct') {
            return self::number(self::value($row, $key));
        }
        if ($key === 'DIL') {
            $inv = self::number(self::value($row, 'INV'));
            $l30 = self::number(self::value($row, 'L30'));
            if ($inv === null || $inv == 0.0 || $l30 === null) {
                return 0.0;
            }

            return ($l30 / $inv) * 100;
        }
        if ($key === 'days_cover') {
            $inv = self::number(self::value($row, 'INV'));
            if ($inv === null) {
                return null;
            }
            $mAvg = self::number(self::value($row, 'm_avg'));
            if ($mAvg === null || $mAvg <= 0) {
                $msl = self::number(self::value($row, 'msl'));
                if ($msl !== null && $msl > 0) {
                    $mAvg = round($msl) / 4;
                }
            }
            if ($mAvg === null || $mAvg <= 0) {
                return null;
            }

            return (float) round($inv / ($mAvg / 30));
        }
        if ($key === 'monthly_sale') {
            $msl = self::number(self::value($row, 'msl'));

            return $msl === null ? 0.0 : round($msl) / 4;
        }
        if ($key === 'MOQ') {
            $nr = strtoupper(trim((string) self::value($row, 'nr')));
            if ($nr === 'NR' || $nr === 'LATER') {
                return 0.0;
            }
            $moq = self::number(self::value($row, 'MOQ'));

            return $moq ?? 0.0;
        }
        if ($key === 'TAT') {
            $mAvg = self::number(self::value($row, 'm_avg')) ?? 0.0;
            $moq = self::number(self::value($row, 'MOQ')) ?? 0.0;
            if ($mAvg <= 0) {
                return null;
            }

            return (float) round($moq / $mAvg);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|object  $row
     */
    private static function isParent(array|object $row, string $sku): bool
    {
        $flag = self::value($row, 'is_parent');
        $flag2 = self::value($row, 'isParent');

        return self::truthy($flag) || self::truthy($flag2) || str_contains($sku, 'PARENT');
    }

    private static function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $text = strtoupper(trim((string) $value));

        return in_array($text, ['1', 'YES', 'TRUE'], true);
    }

    /**
     * @param  array{points?: mixed}  $rule
     */
    private static function points(array $rule): float
    {
        return is_numeric($rule['points'] ?? null) ? (float) $rule['points'] : 1.0;
    }

    private static function bound(mixed $value): ?float
    {
        if ($value === '' || $value === null) {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private static function number(mixed $value): ?float
    {
        if ($value === '' || $value === null || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * @param  array<string, mixed>|object  $row
     */
    private static function value(array|object $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return $row->{$key} ?? null;
    }
}
