<?php

namespace App\Support;

use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAccountState;
use App\Models\ShopifyCouponItem;

/**
 * SKU => coupon % for the SKUs that sit on a Shopify coupon that is running right now. The pricing page's NPFT C column
 * (NPFT% after the coupon) shows a value only on these rows.
 *
 * Running = the coupon's Shopify status is ACTIVE, it has started and has not ended, and the SKU is a verified item of it
 * (not taken off because it sold). When a SKU is on several running coupons the biggest % wins. Any database problem gives an
 * empty map, so the column is simply blank.
 */
final class ShopifyCouponRowPcts
{
    /** @return array<string, float> upper-case SKU => percent */
    public static function forAccount(string $account): array
    {
        try {
            if (! ShopifyCouponAccountState::tableExists()) {
                return [];
            }
            $now = now();
            $coupons = ShopifyCoupon::query()
                ->where('account', $account)
                ->where('shopify_status', 'ACTIVE')
                ->where('percentage', '>', 0)
                ->get(['id', 'percentage', 'starts_at', 'ends_at'])
                ->filter(static fn ($c) => ($c->starts_at === null || $c->starts_at <= $now) && ($c->ends_at === null || $c->ends_at > $now));
            if ($coupons->isEmpty()) {
                return [];
            }
            $pct = $coupons->pluck('percentage', 'id');
            $out = [];
            ShopifyCouponItem::query()
                ->whereIn('shopify_coupon_id', $pct->keys()->all())
                ->where('state', 'verified')
                ->get(['shopify_coupon_id', 'sku'])
                ->each(static function ($item) use ($pct, &$out) {
                    $sku = strtoupper(trim((string) $item->sku));
                    if ($sku === '') {
                        return;
                    }
                    $p = (float) ($pct[$item->shopify_coupon_id] ?? 0);
                    if ($p > ($out[$sku] ?? 0)) {
                        $out[$sku] = $p;
                    }
                });

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }
}
