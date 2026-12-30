<?php

namespace App\Support\Marketplace;

/**
 * GPFT% / NPFT% / GROI% / NROI% of one INV DIL band on /active-channel, for Today (t),
 * Yesterday (y) and Projected (p). Each value is the per-SKU Pricing Master % weighted by
 * that SKU's sales in the period (same blending as the Sales by Dil Slab page).
 * Projected sales = L7 ÷ 7 × 30.
 */
class InvBandMargins
{
    /** Period prefix => SkuSalesByWindowService field and multiplier. */
    public const PERIODS = ['t' => ['today', 1.0], 'y' => ['yesterday', 1.0], 'p' => ['l7', 30 / 7]];

    /** Metric => pricing_master_daily_snapshots_sku column. */
    public const METRICS = ['gpft' => 'avg_gpft', 'npft' => 'avg_pft', 'groi' => 'avg_roi', 'nroi' => 'avg_nroi'];

    /** @var array<string, array{0: float, 1: float}> key => [Σ pct × sales, Σ sales] */
    private array $sums = [];

    /** @return list<string> e.g. tgpft, ynroi */
    public static function keys(): array
    {
        $keys = [];
        foreach (array_keys(self::PERIODS) as $period) {
            foreach (array_keys(self::METRICS) as $metric) {
                $keys[] = $period.$metric;
            }
        }

        return $keys;
    }

    /**
     * Per-SKU rates from a snapshot row. Pricing Master saves 0 when a SKU has no listing
     * (profit) or no LP (ROI), so a pair that is entirely 0 / null is treated as unknown.
     *
     * @return array<string, float>
     */
    public static function ratesFromSnapshot(object $row): array
    {
        $rates = [];
        foreach ([['gpft', 'npft'], ['groi', 'nroi']] as $pair) {
            $known = [];
            $any = false;
            foreach ($pair as $metric) {
                $v = $row->{self::METRICS[$metric]} ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                $known[$metric] = (float) $v;
                $any = $any || (float) $v != 0.0;
            }
            if ($any) {
                $rates += $known;
            }
        }

        return $rates;
    }

    /**
     * @param  array<string, float>  $sales  one SKU's SkuSalesByWindowService row
     * @param  array<string, float>  $rates
     */
    public function add(array $sales, array $rates): void
    {
        foreach (self::PERIODS as $period => [$field, $mult]) {
            $w = (float) ($sales[$field] ?? 0) * $mult;
            if ($w <= 0) {
                continue;
            }
            foreach ($rates as $metric => $pct) {
                $k = $period.$metric;
                $this->sums[$k][0] = ($this->sums[$k][0] ?? 0.0) + $pct * $w;
                $this->sums[$k][1] = ($this->sums[$k][1] ?? 0.0) + $w;
            }
        }
    }

    /**
     * Only keys with sales behind them; a missing key means "no value".
     * `sales` is the weight, so the page can blend the Total row.
     *
     * @return array<string, array{pct: float, sales: float}>
     */
    public function result(): array
    {
        $out = [];
        foreach ($this->sums as $k => [$sum, $w]) {
            $out[$k] = ['pct' => round($sum / $w, 2), 'sales' => round($w, 2)];
        }

        return $out;
    }
}
