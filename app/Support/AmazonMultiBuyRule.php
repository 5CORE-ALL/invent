<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Amazon Multi Buy: one extra discount % by quantity (Buy 2 / Buy 3 / Buy 4), the same on every listing.
 *
 * Amazon's API cannot create a store-wide "Buy 2 get X% off" promotion. The one thing it does let a seller write
 * is the per-SKU quantity discount plan (purchasable_offer.quantity_discount_plan), so this rule is sent to
 * each listing as that plan. Stored in a small JSON file, so no migration is needed.
 */
class AmazonMultiBuyRule
{
    public const FILE = 'amazon_multi_buy_rule.json';

    public const RESULT_KEY = 'amazon_multi_buy_last_run';

    public const DEFAULTS = ['buy2' => 1.0, 'buy3' => 2.0, 'buy4' => 3.0];

    public const MAX_PCT = 50.0;

    private const TIERS = ['buy2' => 2, 'buy3' => 3, 'buy4' => 4];

    /**
     * @return array{buy2:float,buy3:float,buy4:float,enabled:bool}
     */
    public static function load(): array
    {
        $out = self::DEFAULTS + ['enabled' => false];
        try {
            $disk = Storage::disk('local');
            $stored = $disk->exists(self::FILE) ? (json_decode((string) $disk->get(self::FILE), true) ?: []) : [];
        } catch (\Throwable $e) {
            $stored = [];
        }
        foreach (array_keys(self::DEFAULTS) as $field) {
            if (isset($stored[$field]) && is_numeric($stored[$field])) {
                $out[$field] = (float) $stored[$field];
            }
        }
        $out['enabled'] = ! empty($stored['enabled']);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $discounts
     * @return array{buy2:float,buy3:float,buy4:float,enabled:bool}
     */
    public static function save(array $discounts, bool $enabled): array
    {
        $out = [
            'buy2' => round((float) $discounts['buy2'], 2),
            'buy3' => round((float) $discounts['buy3'], 2),
            'buy4' => round((float) $discounts['buy4'], 2),
            'enabled' => $enabled,
        ];
        Storage::disk('local')->put(self::FILE, json_encode($out));

        return $out;
    }

    /** Switch the rule off without touching the saved percentages. */
    public static function disable(): array
    {
        $rule = self::load();

        return self::save($rule, false);
    }

    /**
     * Each tier must be above the one before, and Buy 2 above 0.
     *
     * @param  array<string, mixed>  $input
     * @return string|null  An error message, or null when the discounts are fine
     */
    public static function validate(array $input): ?string
    {
        $prev = 0.0;
        foreach (['buy2' => 'Buy 2', 'buy3' => 'Buy 3', 'buy4' => 'Buy 4'] as $field => $label) {
            $v = $input[$field] ?? null;
            if ($v === null || $v === '' || ! is_numeric($v)) {
                return $label.' discount must be a number.';
            }
            $v = (float) $v;
            if ($v <= 0 || $v > self::MAX_PCT) {
                return $label.' discount must be above 0 and at most '.self::MAX_PCT.'%.';
            }
            if ($v <= $prev) {
                return $label.' discount must be higher than the one before it ('.$prev.'%).';
            }
            $prev = $v;
        }

        return null;
    }

    /**
     * The quantity_discount_plan attribute value for Listings API, or null when the rule is off.
     *
     * @param  array<string, mixed>|null  $rule  Defaults to the saved rule
     * @return list<array{schedule: list<array<string, mixed>>}>|null
     */
    public static function plan(?array $rule = null): ?array
    {
        $rule ??= self::load();
        if (empty($rule['enabled']) || self::validate($rule) !== null) {
            return null;
        }

        $levels = [];
        foreach (self::TIERS as $field => $qty) {
            $pct = round((float) $rule[$field], 2);
            $levels[] = ['lower_bound' => $qty, 'value' => $pct == floor($pct) ? (int) $pct : $pct];
        }

        return [[
            'schedule' => [[
                'discount_type' => 'percent',
                'levels' => $levels,
            ]],
        ]];
    }
}
