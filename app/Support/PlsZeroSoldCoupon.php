<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

/**
 * Saved EL30 Dil % coupon settings for /pls-pricing.
 * Same shape as the eBay page row: pls_zero_sold_coupon.
 * No row means Off, so a fresh deploy never writes a Shopify coupon.
 */
final class PlsZeroSoldCoupon
{
    public const ROW = 'pls_zero_sold_coupon';

    /** @return array{enabled: bool, pct: int, slabs: list<array{min:float,max:float,pct:int}>, scope: string, selected_skus: list<string>, coupon_code: string} */
    public static function get(): array
    {
        $defaults = [
            'enabled' => false,
            'pct' => 5,
            'slabs' => EbayDilCoupon::defaults(),
            'scope' => 'all',
            'selected_skus' => [],
            'coupon_code' => 'SAVE05OFF',
        ];
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::ROW)->first();
        } catch (\Throwable) {
            return $defaults;
        }
        if (! $row) {
            return $defaults;
        }
        $vis = is_array($row->visibility) ? $row->visibility : [];
        $slabs = EbayDilCoupon::normalize($vis['slabs'] ?? null);
        if ($slabs === []) {
            $pct = isset($vis['pct']) && is_numeric($vis['pct']) ? (int) round((float) $vis['pct']) : 5;
            $slabs = EbayDilCoupon::fromLegacy($pct);
        }
        $selected = EbayDilCoupon::normalizeSkus($vis['selected_skus'] ?? []);
        $legacyPct = EbayDilCoupon::legacyPct($slabs);

        return [
            'enabled' => filter_var($vis['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'pct' => $legacyPct,
            'slabs' => $slabs,
            'scope' => EbayDilCoupon::effectiveScope($vis['scope'] ?? null, $selected),
            'selected_skus' => $selected,
            'coupon_code' => $legacyPct >= 5 ? EbayDilCoupon::zeroSoldCode($legacyPct) : '',
        ];
    }

    public static function isEnabled(): bool
    {
        return self::get()['enabled'];
    }

    /**
     * @param  list<array{min:float,max:float,pct:int}>|null  $slabs
     * @param  list<string>|null  $selected
     */
    public static function save(bool $enabled, ?array $slabs = null, ?string $scope = null, ?array $selected = null): array
    {
        $cur = self::get();
        $slabs = $slabs !== null ? EbayDilCoupon::normalize($slabs) : $cur['slabs'];
        if ($slabs === []) {
            $slabs = EbayDilCoupon::defaults();
        }
        $selected = $selected !== null ? EbayDilCoupon::normalizeSkus($selected) : $cur['selected_skus'];
        $scope = EbayDilCoupon::effectiveScope($scope ?? $cur['scope'], $selected);
        $legacyPct = EbayDilCoupon::legacyPct($slabs);

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::ROW],
            [
                'visibility' => [
                    'enabled' => $enabled,
                    'pct' => $legacyPct,
                    'slabs' => $slabs,
                    'scope' => $scope,
                    'selected_skus' => $selected,
                    'coupon_code' => $legacyPct >= 5 ? EbayDilCoupon::zeroSoldCode($legacyPct) : '',
                ],
                'column_order' => [],
            ]
        );

        return self::get();
    }
}
