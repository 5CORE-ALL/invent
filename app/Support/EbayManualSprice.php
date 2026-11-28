<?php

namespace App\Support;

/**
 * A S PRC typed (or bulk-set) by hand on an eBay tabulator page.
 *
 * With Sprc Dil, Std prc vs dil and the CVR Price Rule all OFF, the headless blue catch-up must not push an old
 * saved S PRC (nothing prices the SKU any more). A hand-saved S PRC is different: someone chose that price, so it
 * is still pushed until it has gone live. The save stamps SPRICE_MANUAL_VALUE / SPRICE_MANUAL_AT in the data_view
 * value; a later successful push (SPRICE_PUSHED_AT, written by ChannelLivePriceSync::stamp) consumes it.
 */
class EbayManualSprice
{
    public const KEY_VALUE = 'SPRICE_MANUAL_VALUE';

    public const KEY_AT = 'SPRICE_MANUAL_AT';

    /**
     * @param  array<string, mixed>  $value  data_view.value after the new SPRICE was merged in
     * @return array<string, mixed>
     */
    public static function stamp(array $value, float $sprice): array
    {
        $sprice = round($sprice, 2);
        if (! ($sprice > 0)) {
            unset($value[self::KEY_VALUE], $value[self::KEY_AT]);

            return $value;
        }
        $value[self::KEY_VALUE] = $sprice;
        $value[self::KEY_AT] = now()->toDateTimeString();

        return $value;
    }

    /**
     * True while the saved S PRC is the hand-saved one and no push has gone live since that save.
     *
     * @param  array<string, mixed>  $value
     */
    public static function isPending(array $value): bool
    {
        $manual = $value[self::KEY_VALUE] ?? null;
        $saved = $value['SPRICE'] ?? null;
        if (! is_numeric($manual) || ! is_numeric($saved) || ! ((float) $saved > 0)) {
            return false;
        }
        // A rule (or anything else) saved another price after the manual one: that is no longer the manual price.
        if (abs(round((float) $manual, 2) - round((float) $saved, 2)) >= 0.005) {
            return false;
        }
        $at = strtotime((string) ($value[self::KEY_AT] ?? ''));
        if ($at === false) {
            return false;
        }
        $pushedAt = strtotime((string) ($value['SPRICE_PUSHED_AT'] ?? ''));

        return $pushedAt === false || $pushedAt < $at;
    }
}
