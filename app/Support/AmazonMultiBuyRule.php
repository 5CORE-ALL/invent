<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Amazon Multi Buy: Buy 2 / Buy 3 / Buy 4 percent off, stored like the eBay Multi Buy rule
 * and pushed as purchasable_offer.quantity_discount_plan on the US B2B offer.
 * Live US listings accept that plan on B2B; Amazon then applies it to B2B and B2C orders.
 */
class AmazonMultiBuyRule
{
    public const KEY = 'amazon_multi_buy';

    public const CACHE_KEY = 'amazon_multi_buy_rule_v1';

    public const MAX_PCT = 80.0;

    /** @var array{buy2: float, buy3: float, buy4: float} */
    public const DEFAULTS = [
        'buy2' => 1.0,
        'buy3' => 2.0,
        'buy4' => 3.0,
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
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, error: ?string, discounts: array{buy2: float, buy3: float, buy4: float}}
     */
    public static function validate(array $input): array
    {
        $discounts = [];
        foreach (array_keys(self::DEFAULTS) as $field) {
            $v = $input[$field] ?? null;
            $label = strtoupper(str_replace('buy', 'Buy ', $field));
            if ($v === null || $v === '' || ! is_numeric($v) || (float) $v < 0 || (float) $v > self::MAX_PCT) {
                return [
                    'ok' => false,
                    'error' => $label.' discount must be a number between 0 and '.self::MAX_PCT,
                    'discounts' => self::DEFAULTS,
                ];
            }
            $discounts[$field] = round((float) $v, 2);
        }

        if ($discounts['buy3'] > 0 && $discounts['buy2'] > 0 && $discounts['buy3'] < $discounts['buy2']) {
            return ['ok' => false, 'error' => 'Buy 3 must be at least Buy 2.', 'discounts' => $discounts];
        }
        if ($discounts['buy4'] > 0) {
            $floor = $discounts['buy3'] > 0 ? $discounts['buy3'] : $discounts['buy2'];
            if ($floor > 0 && $discounts['buy4'] < $floor) {
                return ['ok' => false, 'error' => 'Buy 4 must be at least the previous tier.', 'discounts' => $discounts];
            }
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

    public static function hasSaved(): bool
    {
        if (is_array(Cache::get(self::CACHE_KEY))) {
            return true;
        }
        try {
            return Schema::hasTable('ebay_sbid_rules')
                && DB::table('ebay_sbid_rules')->where('key', self::KEY)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param  array{buy2: float, buy3: float, buy4: float}  $discounts
     */
    public static function save(array $discounts): void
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
    }

    /**
     * Amazon quantity_discount_plan for the US offer. Null when Buy 2 is 0 (nothing to push).
     *
     * @param  array<string, mixed>|null  $discounts
     * @return list<array{schedule: list<array{discount_type: string, levels: list<array{lower_bound: int, value: float}>}>}>|null
     */
    public static function quantityDiscountPlan(?array $discounts = null): ?array
    {
        $discounts = self::normalize($discounts ?? self::load());
        if ($discounts['buy2'] <= 0) {
            return null;
        }

        $levels = [
            ['lower_bound' => 2, 'value' => $discounts['buy2']],
        ];
        if ($discounts['buy3'] > 0) {
            $levels[] = ['lower_bound' => 3, 'value' => $discounts['buy3']];
        }
        if ($discounts['buy4'] > 0) {
            $levels[] = ['lower_bound' => 4, 'value' => $discounts['buy4']];
        }

        return [[
            'schedule' => [[
                'discount_type' => 'percent',
                'levels' => $levels,
            ]],
        ]];
    }

    /**
     * @param  array<string, mixed>|null  $discounts
     */
    public static function label(?array $discounts = null): string
    {
        $discounts = self::normalize($discounts ?? self::load());
        $parts = [];
        foreach ([2 => 'buy2', 3 => 'buy3', 4 => 'buy4'] as $qty => $field) {
            if ($discounts[$field] > 0) {
                $parts[] = 'Buy '.$qty.' get '.rtrim(rtrim(number_format($discounts[$field], 2, '.', ''), '0'), '.').'% off';
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * Keep Multi Buy on the offer when a price push replaces purchasable_offer.
     *
     * @param  array<string, mixed>  $offer
     * @return array<string, mixed>
     */
    public static function attachToOffer(array $offer): array
    {
        if (! self::hasSaved()) {
            return $offer;
        }
        $plan = self::quantityDiscountPlan();
        if ($plan !== null) {
            $offer['quantity_discount_plan'] = $plan;
        }

        return $offer;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return array<string, mixed>
     */
    public static function attachToAllOffer(array $offer): array
    {
        return self::attachToOffer($offer);
    }
}
