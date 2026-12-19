<?php

namespace App\Support;

/**
 * Public eBay coupon chosen by EL30 Dil % slab.
 * EL30 Dil % = E L30 (eBay L30 units) ÷ INV × 100. INV 0 is not a Dil. The 0–0 slab is E L30 = 0.
 * A coupon percent below 5 or above 80 is off. eBay codes start at 5%.
 */
class EbayDilCoupon
{
    /**
     * Stable key for a slab's From–To range, used to store its daily SKU count history.
     * The page builds the same key (String(Math.round(x * 100) / 100)).
     */
    public static function slabKey(float $min, float $max): string
    {
        return (string) round($min, 2).'-'.(string) round($max, 2);
    }

    /**
     * @return list<array{min:float,max:float,pct:int}>
     */
    public static function defaults(): array
    {
        return [
            ['min' => 0.0, 'max' => 0.0, 'pct' => 5],
            ['min' => 0.01, 'max' => 10.0, 'pct' => 0],
            ['min' => 10.0, 'max' => 25.0, 'pct' => 0],
            ['min' => 25.0, 'max' => 50.0, 'pct' => 0],
            ['min' => 50.0, 'max' => 100.0, 'pct' => 0],
            ['min' => 100.0, 'max' => 9999.0, 'pct' => 0],
        ];
    }

    /**
     * Older saves stored one percent for E L30 = 0. That percent stays on the 0–0 slab.
     *
     * @return list<array{min:float,max:float,pct:int}>
     */
    public static function fromLegacy(int $pct): array
    {
        $slabs = self::defaults();
        $slabs[0]['pct'] = self::couponPercent($pct);

        return $slabs;
    }

    /**
     * @return list<array{min:float,max:float,pct:int}>
     */
    public static function normalize(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! is_numeric($row['min'] ?? null) || ! is_numeric($row['max'] ?? null)) {
                continue;
            }
            $min = round((float) $row['min'], 2);
            $max = round((float) $row['max'], 2);
            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }
            $out[] = [
                'min' => $min,
                'max' => $max,
                'pct' => self::couponPercent($row['pct'] ?? 0),
            ];
            if (count($out) >= 40) {
                break;
            }
        }

        return $out;
    }

    /**
     * eBay keeps a coupon code reserved for good, even after its campaign ENDED ("couponCode ... must be unique
     * across eBay", error 345145). The 0-sold campaign lasts 30 days, so every renewal needs a new code.
     * The base code (SAVE05OFF) is used first. A renewal adds a generation number: SAVE05OFF2, SAVE05OFF3 ...
     * (8-15 letters and digits, so up to 15 characters).
     */
    public static function zeroSoldCode(int $pct, int $generation = 1): string
    {
        $pct = max(5, min(80, $pct));
        $base = 'SAVE'.str_pad((string) $pct, 2, '0', STR_PAD_LEFT).'OFF';

        return $generation <= 1 ? $base : substr($base.$generation, 0, 15);
    }

    /**
     * Percent of a 0-sold coupon code (SAVE05OFF, SAVE05OFF2, ...). Null when the code is not a 0-sold coupon code,
     * so other campaigns (PEF CPN SAVE05PCT, CORE5SAVE09, ...) are never touched by the 0-sold automation.
     */
    public static function zeroSoldCodePercent(?string $code): ?int
    {
        if (preg_match('/^SAVE(\d{1,2})OFF(\d{0,3})$/', strtoupper(trim((string) $code)), $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    public static function isZeroSoldCode(?string $code): bool
    {
        return self::zeroSoldCodePercent($code) !== null;
    }

    /**
     * True when two saved/wanted codes are the same coupon: both empty, or the same 0-sold percent.
     * A renewed campaign changes the code string (SAVE05OFF -> SAVE05OFF2) but not the coupon the SKU is on.
     */
    public static function sameZeroSoldCoupon(?string $a, ?string $b): bool
    {
        $a = strtoupper(trim((string) $a));
        $b = strtoupper(trim((string) $b));
        if ($a === '' || $b === '') {
            return $a === $b;
        }
        $pa = self::zeroSoldCodePercent($a);
        $pb = self::zeroSoldCodePercent($b);

        return $pa !== null && $pa === $pb;
    }

    public static function couponPercent(mixed $pct): int
    {
        if (! is_numeric($pct)) {
            return 0;
        }
        $n = (int) round((float) $pct);
        if ($n < 5 || $n > 80) {
            return 0;
        }

        return $n;
    }

    /**
     * Percent for this E L30 and INV. 0 means no coupon.
     *
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     */
    public static function percentFor(float $el30, float $inv, array $slabs): int
    {
        if ($inv <= 0 || $slabs === []) {
            return 0;
        }
        $dil = ($el30 / $inv) * 100;
        $prevMax = null;
        foreach ($slabs as $slab) {
            if (self::contains($dil, $el30, $slab, $prevMax)) {
                return self::couponPercent($slab['pct'] ?? 0);
            }
            $prevMax = (float) ($slab['max'] ?? 0);
        }

        return 0;
    }

    /**
     * Coupon percent of the 0–0 slab (E L30 = 0) = this account's 0-sold coupon %. 0 when there is no such slab or
     * its percent is off. This is the ONLY percent the strict 0-sold automation ever uses.
     *
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     */
    public static function zeroSoldSlabPercent(array $slabs): int
    {
        foreach ($slabs as $slab) {
            if (abs((float) ($slab['min'] ?? 0)) < 0.0000001 && abs((float) ($slab['max'] ?? 0)) < 0.0000001) {
                return self::couponPercent($slab['pct'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * STRICT 0-sold rule (Coupon Automation): a SKU is eligible only while its E L30 is exactly 0.
     * E L30 >= 1 is never eligible, whatever percent an above-zero slab offers (eBay 2's 0.01–5% slab, every
     * eBay 3 slab ...). INV <= 0 is still "no coupon", as in percentFor(). Returns 0 = not eligible / no coupon.
     *
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     */
    public static function strictZeroPercent(float $el30, float $inv, array $slabs): int
    {
        if ($inv <= 0 || $el30 > 0.0000001) {
            return 0;
        }

        return self::zeroSoldSlabPercent($slabs);
    }

    /**
     * @param  array{min?:float,max?:float,pct?:int}  $slab
     */
    public static function contains(float $dil, float $el30, array $slab, ?float $prevMax): bool
    {
        $min = (float) ($slab['min'] ?? 0);
        $max = (float) ($slab['max'] ?? 0);
        if (abs($min) < 0.0000001 && abs($max) < 0.0000001) {
            return abs($el30) < 0.0000001;
        }
        $shares = $prevMax !== null && abs($min - $prevMax) < 0.0001;
        $loOk = $shares ? $dil > $min : $dil >= $min;

        return $loOk && $dil <= $max;
    }

    public const SCOPE_ALL = 'all';

    public const SCOPE_SELECTED = 'selected';

    /** Most SKUs one selection can hold (keeps the saved setting small). */
    public const MAX_SELECTED_SKUS = 20000;

    /**
     * Clean a list of SKUs (array or comma / line separated text): trimmed, de-duplicated (case-insensitive),
     * PARENT rows dropped, first spelling kept.
     *
     * @return list<string>
     */
    public static function normalizeSkus(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;\t]+/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($raw as $sku) {
            if (! is_scalar($sku)) {
                continue;
            }
            $sku = trim((string) $sku);
            $key = strtoupper($sku);
            if ($sku === '' || strlen($sku) > 255 || isset($seen[$key]) || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $sku;
            if (count($out) >= self::MAX_SELECTED_SKUS) {
                break;
            }
        }

        return $out;
    }

    /**
     * "selected" with nothing selected would take the coupon off every SKU, so it counts as "all".
     *
     * @param  list<string>  $skus
     */
    public static function effectiveScope(mixed $scope, array $skus): string
    {
        return $scope === self::SCOPE_SELECTED && $skus !== [] ? self::SCOPE_SELECTED : self::SCOPE_ALL;
    }

    /**
     * Upper-cased lookup of a SKU list, for skuInScope().
     *
     * @param  list<string>  $skus
     * @return array<string, true>
     */
    public static function skuSet(array $skus): array
    {
        $set = [];
        foreach ($skus as $sku) {
            $set[strtoupper(trim((string) $sku))] = true;
        }

        return $set;
    }

    /**
     * Whether the coupon rule applies to this SKU: every SKU in scope "all", only the chosen ones in "selected".
     *
     * @param  array<string, true>  $set  from skuSet()
     */
    public static function skuInScope(string $scope, array $set, string $sku): bool
    {
        return $scope !== self::SCOPE_SELECTED || isset($set[strtoupper(trim($sku))]);
    }

    /**
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     */
    public static function legacyPct(array $slabs): int
    {
        foreach ($slabs as $slab) {
            $min = (float) ($slab['min'] ?? 0);
            $max = (float) ($slab['max'] ?? 0);
            if (abs($min) < 0.0000001 && abs($max) < 0.0000001) {
                return self::couponPercent($slab['pct'] ?? 0);
            }
        }
        foreach ($slabs as $slab) {
            $pct = self::couponPercent($slab['pct'] ?? 0);
            if ($pct >= 5) {
                return $pct;
            }
        }

        return 0;
    }
}
