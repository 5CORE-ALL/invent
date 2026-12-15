<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Vinted LMP competitors (same shape as MacySkuCompetitor / ReverbSkuCompetitor).
 */
class VintedSkuCompetitor extends Model
{
    protected $table = 'vinted_sku_competitors';

    protected $fillable = [
        'sku',
        'item_id',
        'marketplace',
        'product_link',
        'image',
        'product_title',
        'price',
        'ignored',
        'shipping_cost',
        'total_price',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'ignored' => 'boolean',
        'shipping_cost' => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public static function normalizeSkuKey(?string $sku): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim((string) $sku)));
    }

    /**
     * Competitors with a price, grouped by normalized SKU, cheapest first.
     */
    public static function buildGroupedLookup(string $marketplace = 'vinted'): Collection
    {
        return self::where('marketplace', $marketplace)
            ->where('total_price', '>', 0)
            ->orderBy('total_price', 'asc')
            ->get()
            ->groupBy(fn ($item) => self::normalizeSkuKey($item->sku));
    }

    /**
     * @return list<string>
     */
    public static function resolveLookupKeys(string $sku): array
    {
        $keys = [];
        $normalized = self::normalizeSkuKey($sku);
        if ($normalized !== '') {
            $keys[] = $normalized;
        }
        foreach ([' OPEN BOX', ' USED', ' 4PCS', ' 3PCS', ' 2PCS', ' WOG'] as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                $keys[] = trim(substr($normalized, 0, -strlen($suffix)));
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Competitors of one SKU (cheapest first).
     */
    public static function getCompetitorsForSku(string $sku, string $marketplace = 'vinted'): Collection
    {
        return self::whereRaw('UPPER(REPLACE(REPLACE(REPLACE(REPLACE(sku, CHAR(10), " "), CHAR(13), " "), CHAR(9), " "), "  ", " ")) = ?', [self::normalizeSkuKey($sku)])
            ->where('marketplace', $marketplace)
            ->where('total_price', '>', 0)
            ->orderBy('total_price', 'asc')
            ->get();
    }

    /**
     * One entry per Item ID (the cheapest when repeated), cheapest first.
     *
     * @param  iterable<mixed>  $competitors
     */
    public static function dedupeByItemId(iterable $competitors): Collection
    {
        $byItemId = [];

        foreach ($competitors as $competitor) {
            $itemId = strtolower(trim((string) ($competitor->item_id ?? '')));
            $key = $itemId !== '' ? 'item:'.$itemId : 'id:'.(string) ($competitor->id ?? spl_object_id($competitor));

            if (! isset($byItemId[$key])) {
                $byItemId[$key] = $competitor;
                continue;
            }

            $existing = (float) ($byItemId[$key]->total_price ?? 0);
            $candidate = (float) ($competitor->total_price ?? 0);
            if ($candidate > 0 && ($existing <= 0 || $candidate < $existing)) {
                $byItemId[$key] = $competitor;
            }
        }

        return collect(array_values($byItemId))
            ->sortBy(fn ($entry) => (float) ($entry->total_price ?? 0))
            ->values();
    }
}
