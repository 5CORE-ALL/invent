<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

final class Ebay2PromotedBudgetCap
{
    private const CHANNEL = 'ebay2_kw_promoted_budget_cap';

    public const DEFAULTS = [
        'enabled' => false,
        'acos_from' => 30,
        'acos_cap' => 1,
        'high_acos_from' => 40,
        'high_acos_cap' => 1,
        'dil_above' => 50,
        'dil_cap' => 1,
    ];

    public static function load(): array
    {
        $saved = ChannelTabulatorColumnSetting::where('channel_name', self::CHANNEL)->first()?->visibility;

        return ($saved ?? []) + self::DEFAULTS;
    }

    public static function save(array $rule): void
    {
        ChannelTabulatorColumnSetting::updateOrCreate(
            ['channel_name' => self::CHANNEL],
            ['visibility' => $rule, 'column_order' => array_keys(self::DEFAULTS)]
        );
    }

    // ACOS tiers are exclusive. Dil is independent and can only lower the result.
    public static function apply(array $rule, ?int $sbgt, ?float $acos, ?float $dil): ?int
    {
        if (! $rule['enabled'] || $sbgt === null || $sbgt <= 0) {
            return $sbgt;
        }

        if ($acos !== null && $acos >= $rule['high_acos_from']) {
            $sbgt = min($sbgt, (int) $rule['high_acos_cap']);
        } elseif ($acos !== null && $acos >= $rule['acos_from']) {
            $sbgt = min($sbgt, (int) $rule['acos_cap']);
        }

        if ($dil !== null && $dil > $rule['dil_above']) {
            $sbgt = min($sbgt, (int) $rule['dil_cap']);
        }

        return $sbgt;
    }
}
