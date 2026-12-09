<?php

namespace App\Support;

use App\Models\GoogleShoppingBgtAcosLtRuleSetting;

/**
 * Campaign lifetime ACOS % (all-time Spend ÷ all-time Sales × 100) → suggested daily budget part (BGT ACOS LT), added to SBGT.
 * Stored in a Google-only table. The default slabs add 0, so SBGT does not change until you set values.
 * From / To / BGT may be negative.
 */
final class GoogleShoppingBgtAcosLtRule extends GoogleShoppingBgtSlabRule
{
    /**
     * Extra pause condition: when this block gives BGT 0, the ad is paused only if its lifetime spend is at least this
     * many dollars; below it the ad keeps running (SBGT is lifted to $1 if the other parts would have zeroed it).
     */
    public const PAUSE_MIN_LT_SPEND = 30.0;

    /**
     * What a BGT 0 on this block means for the campaign.
     *
     * @param  int|null  $hitBgt  BGT the lifetime-ACOS slab gave (null = no slab matched / ACOS unknown)
     * @return 'pause'|'run'|null  null = the block did not give 0, so the rule does not apply
     */
    public static function zeroBlockDecision(?int $hitBgt, ?float $spendLifetime, ?array $rule = null): ?string
    {
        if ($hitBgt === null || $hitBgt !== 0) {
            return null;
        }
        // Untouched default slabs are all 0 — that is "not configured", never a reason to pause every campaign.
        $configured = false;
        foreach (($rule ?? static::resolvedRule())['bands'] ?? [] as $band) {
            if (is_array($band) && (int) ($band['bgt'] ?? 0) !== 0) {
                $configured = true;
                break;
            }
        }
        if (! $configured) {
            return null;
        }
        $spend = $spendLifetime !== null && is_finite($spendLifetime) ? $spendLifetime : 0.0;

        return $spend >= self::PAUSE_MIN_LT_SPEND ? 'pause' : 'run';
    }

    public static function cacheKey(): string
    {
        return 'google_shopping_bgt_acos_lt_rule_resolved_v1';
    }

    public static function tableName(): string
    {
        return 'google_shopping_bgt_acos_lt_rule_settings';
    }

    public static function modelClass(): string
    {
        return GoogleShoppingBgtAcosLtRuleSetting::class;
    }

    public static function fromKey(): string
    {
        return 'acos_lt_from';
    }

    public static function toKey(): string
    {
        return 'acos_lt_to';
    }

    public static function slabNoun(): string
    {
        return 'ACOS LT';
    }

    public static function treatMissingInputAsZero(): bool
    {
        return false;
    }

    /**
     * @return array<int, array{acos_lt_from: float, acos_lt_to: float, bgt: int, label: string, color: string}>
     */
    public static function defaultBands(): array
    {
        return [
            ['acos_lt_from' => 0, 'acos_lt_to' => 10, 'bgt' => 0, 'label' => 'Pink', 'color' => '#e83e8c'],
            ['acos_lt_from' => 10, 'acos_lt_to' => 20, 'bgt' => 0, 'label' => 'Green', 'color' => '#28a745'],
            ['acos_lt_from' => 20, 'acos_lt_to' => 30, 'bgt' => 0, 'label' => 'Blue', 'color' => '#2563eb'],
            ['acos_lt_from' => 30, 'acos_lt_to' => 40, 'bgt' => 0, 'label' => 'Yellow', 'color' => '#ffc107'],
            ['acos_lt_from' => 40, 'acos_lt_to' => 9999, 'bgt' => 0, 'label' => 'Red', 'color' => '#a00211'],
        ];
    }
}
