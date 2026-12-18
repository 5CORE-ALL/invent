<?php

namespace App\Support;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves a thumbnail URL per SKU: shopify_skus.image_src, then product_master Values JSON,
 * then product_master image columns.
 */
class SkuImageResolver
{
    private const VALUE_KEYS = ['image_path', 'main_image', 'image1', 'image2', 'image3'];
    private const COLUMNS = ['image_path', 'main_image', 'main_image_brand', 'image1', 'image2', 'image3'];

    /**
     * @param  iterable<string>  $skus
     * @return array<string, string> map of strtolower(trim(sku)) => url (SKUs without an image are omitted)
     */
    public static function forSkus(iterable $skus): array
    {
        $keys = collect($skus)
            ->map(fn ($s) => strtolower(trim((string) $s)))
            ->filter()
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, $keys->count(), '?'));
        $out = [];

        $shopify = ShopifySku::query()
            ->select(['sku', 'image_src'])
            ->whereRaw('LOWER(TRIM(sku)) IN ('.$placeholders.')', $keys->all())
            ->get();
        foreach ($shopify as $s) {
            $k = strtolower(trim((string) $s->sku));
            $u = self::normalize($s->image_src ?? null);
            if ($u && ! isset($out[$k])) {
                $out[$k] = $u;
            }
        }

        $missing = $keys->reject(fn ($k) => isset($out[$k]))->values();
        if ($missing->isEmpty()) {
            return $out;
        }

        $select = ['sku'];
        if (Schema::hasColumn('product_master', 'Values')) {
            $select[] = 'Values';
        }
        foreach (self::COLUMNS as $col) {
            if (Schema::hasColumn('product_master', $col)) {
                $select[] = $col;
            }
        }

        $ph = implode(',', array_fill(0, $missing->count(), '?'));
        $pms = ProductMaster::query()
            ->select($select)
            ->whereRaw('LOWER(TRIM(sku)) IN ('.$ph.')', $missing->all())
            ->get();

        foreach ($pms as $p) {
            $k = strtolower(trim((string) $p->sku));
            if (isset($out[$k])) {
                continue;
            }

            $values = $p->Values ?? [];
            if (is_string($values)) {
                $values = json_decode($values, true) ?: [];
            }
            if (! is_array($values)) {
                $values = [];
            }

            $url = null;
            foreach (self::VALUE_KEYS as $vk) {
                $url = self::normalize(isset($values[$vk]) ? (string) $values[$vk] : null);
                if ($url) {
                    break;
                }
            }
            if (! $url) {
                foreach (self::COLUMNS as $col) {
                    if (in_array($col, $select, true)) {
                        $url = self::normalize($p->{$col} ?? null);
                        if ($url) {
                            break;
                        }
                    }
                }
            }
            if ($url) {
                $out[$k] = $url;
            }
        }

        return $out;
    }

    private static function normalize(?string $path): ?string
    {
        $p = trim((string) ($path ?? ''));
        if ($p === '') {
            return null;
        }
        if (str_starts_with($p, '//')) {
            return 'https:'.$p;
        }
        if (preg_match('#^https?://#i', $p) || str_starts_with($p, 'data:')) {
            return $p;
        }

        return '/'.ltrim(str_replace('\\', '/', $p), '/');
    }
}
