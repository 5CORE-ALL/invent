<?php

namespace App\Support\Marketplace;

use App\Services\MarketplaceManager\TemuGoodsStatusSync;

/**
 * /new-temuone live B Price / Price come from a finished Temu 1 listing.
 * Incomplete, Draft, and Deleted goods can still hold a supplier price on Temu,
 * but the listing page does not treat them as Listed.
 */
class TemuOneListedPrice
{
    /** @var list<string> */
    private const UNLISTED_STATUSES = ['incomplete', 'draft', 'deleted', 'recycle', 'removed'];

    /** @var list<string> */
    private const LISTED_STATUSES = ['active', 'inactive'];

    public static function showsLivePrice(string $sku, mixed $goodsId, ?string $listingStatus = null): bool
    {
        return self::showsLivePriceForStatus(self::sellerStatus($sku), $goodsId, $listingStatus);
    }

    public static function showsLivePriceForStatus(?string $sellerStatus, mixed $goodsId, ?string $listingStatus = null): bool
    {
        $seller = strtolower(trim((string) $sellerStatus));
        if (in_array($seller, self::UNLISTED_STATUSES, true)) {
            return false;
        }
        if (in_array($seller, self::LISTED_STATUSES, true)) {
            return true;
        }

        return ListingCountsEngine::temuLiveGoodsId($listingStatus, $goodsId) !== '';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function clearLivePrice(array $row): array
    {
        $row['base_price'] = 0;
        $row['r_price'] = 0;
        $row['t_price'] = 0;
        $row['temu_price'] = 0;
        $row['profit_percent'] = 0;
        $row['roi_percent'] = 0;
        $row['npft_percent'] = 0;
        $row['nroi_percent'] = 0;
        if (array_key_exists('gpft_dollar', $row)) {
            $row['gpft_dollar'] = 0;
        }

        return $row;
    }

    private static function sellerStatus(string $sku): ?string
    {
        try {
            $cache = TemuGoodsStatusSync::read();
        } catch (\Throwable $e) {
            return null;
        }
        $bySku = (is_array($cache) && is_array($cache['skus'] ?? null)) ? $cache['skus'] : [];
        $hit = $bySku[TemuGoodsStatusSync::key($sku)] ?? null;
        if (! is_array($hit)) {
            return null;
        }
        $status = trim((string) ($hit['status'] ?? ''));

        return $status !== '' ? $status : null;
    }
}
