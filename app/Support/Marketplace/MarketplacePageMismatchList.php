<?php

namespace App\Support\Marketplace;

use Illuminate\Support\Facades\Cache;

/**
 * The Inv SKU Mismatch list a marketplace listings page just showed.
 *
 * The "Push Shopify inventory" button recomputes its own list in a second request. That second pass can come back
 * empty (live listing cache cleared by an earlier push, local qty already set to the push target) while the tab
 * still lists SKUs, so the button said "No mismatch SKUs to sync". The page now leaves the list it showed here and
 * the button includes it, so the button always pushes what the tab shows.
 */
final class MarketplacePageMismatchList
{
    private const TTL_MINUTES = 20;

    private static function key(string $channel): string
    {
        return 'mm_page_mismatch_list:'.strtolower(trim($channel));
    }

    /**
     * @param  array<int, mixed>  $skus
     */
    public static function remember(?string $channel, array $skus): void
    {
        $channel = strtolower(trim((string) $channel));
        if ($channel === '') {
            return;
        }
        try {
            Cache::put(self::key($channel), array_values(array_map('strval', $skus)), now()->addMinutes(self::TTL_MINUTES));
        } catch (\Throwable $e) {
            // the button falls back to its own list
        }
    }

    /**
     * @return list<string>
     */
    public static function recall(string $channel): array
    {
        try {
            $list = Cache::get(self::key($channel));

            return is_array($list) ? array_values(array_map('strval', $list)) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function forget(string $channel): void
    {
        try {
            Cache::forget(self::key($channel));
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
