<?php

namespace App\Support;

use App\Services\Ebay1VolumePricingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business 5 Core volume pricing. Same Buy 2 / Buy 3 / Buy 4 math as eBay 1:
 * Weight slab + Dil range + Std NPFT % range, one discount per SKU.
 */
class Business5CoreVolumePricingRule
{
    public const KEY = 'business5core_volume_pricing';

    public const CACHE_KEY = 'business5core_volume_pricing_rule_v2';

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
     * @return array<string, mixed>
     */
    public static function loadRules(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && isset($cached['weight'])) {
            return EbayVolumePricingRule::merge($cached);
        }

        $saved = self::readStored();
        if (self::isLegacyFlat($saved)) {
            $rules = self::fromEbay();
            self::writeStored($rules);

            return $rules;
        }

        $rules = EbayVolumePricingRule::merge(is_array($saved) ? $saved : self::fromEbay());
        Cache::put(self::CACHE_KEY, $rules, 86400);

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function saveRules(array $input): array
    {
        $current = self::loadRules();
        $merged = EbayVolumePricingRule::merge([
            'enabled' => array_key_exists('enabled', $input) ? (bool) $input['enabled'] : $current['enabled'],
            'auto_push' => array_key_exists('auto_push', $input) ? (bool) $input['auto_push'] : $current['auto_push'],
            'weight' => $input['weight'] ?? $current['weight'],
            'dil' => $input['dil'] ?? $current['dil'],
            'npft' => $input['npft'] ?? $current['npft'],
        ]);
        self::writeStored($merged);

        return $merged;
    }

    /**
     * Copy the live eBay 1 Volume Pricing slabs onto Business 5 Core.
     *
     * @return array<string, mixed>
     */
    public static function fromEbay(): array
    {
        try {
            $ebay = app(Ebay1VolumePricingService::class)->loadRules();
        } catch (\Throwable) {
            $ebay = EbayVolumePricingRule::defaults();
        }
        $rules = EbayVolumePricingRule::merge($ebay);
        $rules['enabled'] = true;
        $rules['promotion_ids'] = [];
        $rules['promotion_state'] = [];

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $rules
     * @return array{buy2: float, buy3: float, buy4: float, dil: float, npft: ?float, weight_lb: ?float}
     */
    public static function discountsForRow(array $row, ?array $rules = null): array
    {
        $rules = $rules ?? self::loadRules();
        $inv = is_numeric($row['INV'] ?? null) ? (float) $row['INV'] : 0.0;
        $ov = is_numeric($row['L30'] ?? null) ? (float) $row['L30'] : 0.0;
        $std = is_numeric($row['STANDARD_PRICE'] ?? null) ? (float) $row['STANDARD_PRICE'] : 0.0;
        $lp = is_numeric($row['LP_productmaster'] ?? $row['lp'] ?? null) ? (float) ($row['LP_productmaster'] ?? $row['lp']) : 0.0;
        $ship = is_numeric($row['Ship_productmaster'] ?? $row['ship'] ?? null) ? (float) ($row['Ship_productmaster'] ?? $row['ship']) : 0.0;
        $weight = is_numeric($row['wt_act'] ?? $row['weight_lb'] ?? null) ? (float) ($row['wt_act'] ?? $row['weight_lb']) : null;
        $dil = $inv > 0 ? ($ov / $inv) * 100 : 0.0;
        $npft = $std > 0 ? round((($std * 0.70 - $ship - ($lp > 0 ? $lp : 0)) / $std) * 10000) / 100 : null;
        $sum = EbayVolumePricingRule::sum($weight, $dil, $npft, $rules);

        return [
            'buy2' => (float) $sum['buy2'],
            'buy3' => (float) $sum['buy3'],
            'buy4' => (float) $sum['buy4'],
            'dil' => round($dil, 2),
            'npft' => $npft,
            'weight_lb' => $weight,
        ];
    }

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
     * @return array{buy2: float, buy3: float, buy4: float}
     */
    public static function load(): array
    {
        $rules = self::loadRules();
        $weight = is_array($rules['weight'][0] ?? null) ? $rules['weight'][0] : [];

        return self::normalize([
            'buy2' => $weight['buy2'] ?? self::DEFAULTS['buy2'],
            'buy3' => $weight['buy3'] ?? self::DEFAULTS['buy3'],
            'buy4' => $weight['buy4'] ?? self::DEFAULTS['buy4'],
        ]);
    }

    /**
     * @param  array{buy2?: mixed, buy3?: mixed, buy4?: mixed}  $discounts
     * @return array{buy2: float, buy3: float, buy4: float}
     */
    public static function save(array $discounts): array
    {
        return self::load();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, error: ?string, discounts: array{buy2: float, buy3: float, buy4: float}}
     */
    public static function validate(array $input): array
    {
        return ['ok' => true, 'error' => null, 'discounts' => self::normalize($input)];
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
        $sum = [
            'buy2' => (float) (($discounts ?? [])['buy2'] ?? 0),
            'buy3' => (float) (($discounts ?? [])['buy3'] ?? 0),
            'buy4' => (float) (($discounts ?? [])['buy4'] ?? 0),
        ];
        $accepted = EbayVolumePricingRule::ebayTiers($sum);
        $tiers = [[
            'qty' => 1,
            'percent' => 0.0,
            'price' => number_format($unitPrice, 2, '.', ''),
        ]];
        foreach ($accepted as $tier) {
            $price = round($unitPrice * (1 - ((float) $tier['percent'] / 100)), 2);
            if ($price < 0.01 || $price >= $unitPrice) {
                continue;
            }
            $tiers[] = [
                'qty' => (int) $tier['qty'],
                'percent' => (float) $tier['percent'],
                'price' => number_format($price, 2, '.', ''),
            ];
        }

        return $tiers;
    }

    /**
     * @param  array<string, mixed>|null  $rules
     */
    public static function label(?array $rules = null): string
    {
        $rules = $rules ?? self::loadRules();
        $on = ! empty($rules['enabled']) ? 'On' : 'Off';

        return 'eBay slabs '.$on.' · Buy 2 / Buy 3 / Buy 4 = Weight + Dil + Std NPFT';
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readStored(): ?array
    {
        try {
            if (! Schema::hasTable('ebay_sbid_rules')) {
                return null;
            }
            $row = DB::table('ebay_sbid_rules')->where('key', self::KEY)->first();
            if (! $row) {
                return null;
            }
            $stored = is_array($row->rule) ? $row->rule : json_decode((string) $row->rule, true);

            return is_array($stored) ? $stored : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $rules
     */
    private static function writeStored(array $rules): void
    {
        Cache::put(self::CACHE_KEY, $rules, 86400);
        Cache::forget('business5core_volume_pricing_rule_v1');
        try {
            if (! Schema::hasTable('ebay_sbid_rules')) {
                return;
            }
            DB::table('ebay_sbid_rules')->updateOrInsert(
                ['key' => self::KEY],
                ['rule' => json_encode($rules), 'updated_at' => now(), 'created_at' => now()]
            );
        } catch (\Throwable) {
            // The cache copy is enough for this request; the next save retries the table.
        }
    }

    /**
     * @param  array<string, mixed>|null  $saved
     */
    private static function isLegacyFlat(?array $saved): bool
    {
        if ($saved === null) {
            return true;
        }

        return ! isset($saved['weight']) && (isset($saved['buy2']) || isset($saved['buy3']) || isset($saved['buy4']));
    }

    private static function pct(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
