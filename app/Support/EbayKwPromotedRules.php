<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class EbayKwPromotedRules
{
    // Reuse the calculation formats, never the Amazon settings or caches.
    private const FORMATS = [
        'sbid' => AmazonAdsSbidRule::class,
        'acos' => AmazonAcosSbgtRule::class,
        'cvr' => AmazonAdsBgtCvrRule::class,
        'dil' => AmazonAdsBgtDilRule::class,
    ];

    public static function load(string $account): array
    {
        $stored = DB::table('ebay_kw_promoted_rules')->where('account', $account)->pluck('rule', 'key');
        $rules = [];
        foreach (self::FORMATS as $key => $format) {
            $rules[$key] = isset($stored[$key])
                ? $format::normalizeRule(json_decode($stored[$key], true, 512, JSON_THROW_ON_ERROR))
                : $format::defaults();
        }

        return $rules;
    }

    /** Validate all submitted bands before writing any of them. */
    public static function save(string $account, array $rules): array
    {
        $rows = [];
        $normalized = [];
        foreach ($rules as $key => $input) {
            $format = self::FORMATS[$key];
            $normalized[$key] = $format::normalizeRule($input);
            $rows[] = [
                'account' => $account,
                'key' => $key,
                'rule' => json_encode($normalized[$key], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('ebay_kw_promoted_rules')->upsert($rows, ['account', 'key'], ['rule', 'updated_at']);

        return $normalized;
    }
}
