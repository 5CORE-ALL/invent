<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * eBay 1 Bundle Discount: one flat extra discount by how many items the buyer takes from the store.
 * Buy 2 = 3%, Buy 3 = 6%, Buy 4 = 10% unless changed on the page. Same % on every SKU.
 */
class Ebay1BundleDiscountRule
{
    public const KEY = 'ebay1_bundle_discount';

    public const RESULT_KEY = 'ebay1_bundle_discount_last_run';

    public const DEFAULTS = ['buy2' => 3.0, 'buy3' => 6.0, 'buy4' => 10.0];

    /**
     * @return array{buy2:float,buy3:float,buy4:float}
     */
    public static function load(): array
    {
        $out = self::DEFAULTS;
        if (! Schema::hasTable('ebay_sbid_rules')) {
            return $out;
        }
        $row = DB::table('ebay_sbid_rules')->where('key', self::KEY)->first();
        $stored = $row ? (json_decode((string) $row->rule, true) ?: []) : [];
        foreach (array_keys($out) as $field) {
            if (isset($stored[$field]) && is_numeric($stored[$field])) {
                $out[$field] = (float) $stored[$field];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $discounts
     * @return array{buy2:float,buy3:float,buy4:float}
     */
    public static function save(array $discounts): array
    {
        $out = [
            'buy2' => round((float) $discounts['buy2'], 2),
            'buy3' => round((float) $discounts['buy3'], 2),
            'buy4' => round((float) $discounts['buy4'], 2),
        ];
        DB::table('ebay_sbid_rules')->updateOrInsert(
            ['key' => self::KEY],
            ['rule' => json_encode($out), 'updated_at' => now()]
        );

        return $out;
    }

    /**
     * eBay needs each tier strictly above the one before, and Buy 2 above 0.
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
            if ($v <= 0 || $v > EbayVolumePricingRule::MAX_PCT) {
                return $label.' discount must be above 0 and at most '.EbayVolumePricingRule::MAX_PCT.'%.';
            }
            if ($v <= $prev) {
                return $label.' discount must be higher than the one before it ('.$prev.'%).';
            }
            $prev = $v;
        }

        return null;
    }
}
