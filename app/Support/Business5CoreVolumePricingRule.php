<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business 5 Core volume pricing: Buy 2 / Buy 3 / Buy 4 percent off the listing Price.
 * Same idea as eBay Volume Pricing and Alibaba Bundle Discount. Defaults 3% / 6% / 10%.
 */
class Business5CoreVolumePricingRule
{
    public const KEY = 'business5core_volume_pricing';

    public const CACHE_KEY = 'business5core_volume_pricing_rule_v1';

    public const RESULT_KEY = 'business5core_volume_pricing_last_run';

    public const LOCK_KEY = 'business5core_volume_pricing_apply_lock';

    public const MAX_PCT = 80.0;

    /** @var array{buy2: float, buy3: float, buy4: float} */
    public const DEFAULTS = [
        'buy2' => 3.0,
        'buy3' => 6.0,
        'buy4' => 10.0,
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array{buy2: float, buy3: float, buy4: float}
     */
    public static function normalize(array $input): array
    {
        $out = [];
        foreach (self::DEFAULTS as $field => $default) {
            $v = $input[$field] ?? $default;
            $out[$field] = is_numeric($v) ? round((float) $v, 2) : $default;
        }

        return $out;
    }

    /**
     * Each tier must be above 0 and strictly higher than the one before.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, error: ?string, discounts: array{buy2: float, buy3: float, buy4: float}}
     */
    public static function validate(array $input): array
    {
        $prev = 0.0;
        $discounts = [];
        foreach (['buy2' => 'Buy 2', 'buy3' => 'Buy 3', 'buy4' => 'Buy 4'] as $field => $label) {
            $v = $input[$field] ?? null;
            if ($v === null || $v === '' || ! is_numeric($v)) {
                return ['ok' => false, 'error' => $label.' discount must be a number.', 'discounts' => self::DEFAULTS];
            }
            $v = round((float) $v, 2);
            if ($v <= 0 || $v > self::MAX_PCT) {
                return [
                    'ok' => false,
                    'error' => $label.' discount must be above 0 and at most '.self::MAX_PCT.'%.',
                    'discounts' => self::DEFAULTS,
                ];
            }
            if ($v <= $prev) {
                return [
                    'ok' => false,
                    'error' => $label.' discount must be higher than the one before it ('.$prev.'%).',
                    'discounts' => $discounts + [$field => $v],
                ];
            }
            $discounts[$field] = $v;
            $prev = $v;
        }

        return ['ok' => true, 'error' => null, 'discounts' => $discounts];
    }

    /**
     * @return array{buy2: float, buy3: float, buy4: float}
     */
    public static function load(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return self::normalize($cached);
        }

        try {
            if (Schema::hasTable('ebay_sbid_rules')) {
                $row = DB::table('ebay_sbid_rules')->where('key', self::KEY)->first();
                if ($row) {
                    $stored = json_decode((string) $row->rule, true) ?: [];
                    $discounts = self::normalize(is_array($stored) ? $stored : []);
                    Cache::put(self::CACHE_KEY, $discounts, 86400);

                    return $discounts;
                }
            }
        } catch (\Throwable $e) {
            // Cache still holds a just-saved rule when the rules table cannot be read.
        }

        return self::DEFAULTS;
    }

    /**
     * @param  array{buy2: float, buy3: float, buy4: float}  $discounts
     * @return array{buy2: float, buy3: float, buy4: float}
     */
    public static function save(array $discounts): array
    {
        $discounts = self::normalize($discounts);
        Cache::put(self::CACHE_KEY, $discounts, 86400);
        try {
            if (Schema::hasTable('ebay_sbid_rules')) {
                DB::table('ebay_sbid_rules')->updateOrInsert(
                    ['key' => self::KEY],
                    ['rule' => json_encode($discounts), 'updated_at' => now(), 'created_at' => now()]
                );
            }
        } catch (\Throwable $e) {
            // The cache copy is enough for this request; the next save retries the table.
        }

        return $discounts;
    }

    /**
     * Quantity tiers for one unit price: qty 1 at the listing price, then Buy 2 / 3 / 4.
     *
     * @param  array<string, mixed>|null  $discounts
     * @return list<array{qty: int, percent: float, price: string}>
     */
    public static function tiers(float $unitPrice, ?array $discounts = null): array
    {
        $unitPrice = round($unitPrice, 2);
        if ($unitPrice < 0.01) {
            return [];
        }
        $discounts = self::normalize($discounts ?? self::load());
        $tiers = [[
            'qty' => 1,
            'percent' => 0.0,
            'price' => number_format($unitPrice, 2, '.', ''),
        ]];
        foreach ([2 => 'buy2', 3 => 'buy3', 4 => 'buy4'] as $qty => $field) {
            $price = round($unitPrice * (1 - $discounts[$field] / 100), 2);
            if ($price < 0.01 || $price >= $unitPrice) {
                continue;
            }
            $tiers[] = [
                'qty' => $qty,
                'percent' => $discounts[$field],
                'price' => number_format($price, 2, '.', ''),
            ];
        }

        return $tiers;
    }

    public static function label(?array $discounts = null): string
    {
        $discounts = self::normalize($discounts ?? self::load());

        return 'Buy 2 get '.self::pct($discounts['buy2']).'% off · Buy 3 get '.self::pct($discounts['buy3']).'% off · Buy 4 get '.self::pct($discounts['buy4']).'% off';
    }

    private static function pct(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
