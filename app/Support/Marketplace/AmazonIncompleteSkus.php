<?php

namespace App\Support\Marketplace;

use App\Models\AmazonDatasheet;

/**
 * Seller SKUs that exist on Amazon but cannot be bought (incomplete: no title / images / offer).
 * Their ASIN shows up in the datasheet and in listing-status rows, which must not make the SKU count as "Listed"
 * on the Amazon listing page. Stored in a file so `optimize:clear` does not wipe it.
 */
final class AmazonIncompleteSkus
{
    private static ?array $loaded = null;

    private static function path(): string
    {
        return storage_path('app/amazon_incomplete_skus.json');
    }

    /** @return array<string, string> normalized key => sku */
    private static function read(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }
        $data = [];
        if (is_file(self::path())) {
            $decoded = json_decode((string) @file_get_contents(self::path()), true);
            $data = is_array($decoded) ? $decoded : [];
        }

        return self::$loaded = $data;
    }

    private static function write(array $data): void
    {
        self::$loaded = $data;
        @file_put_contents(self::path(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    private static function key(string $sku): string
    {
        return AmazonDatasheet::normalizeSkuForLookup(trim($sku));
    }

    public static function mark(string $sku): void
    {
        $key = self::key($sku);
        if ($key === '') {
            return;
        }
        $data = self::read();
        $data[$key] = trim($sku);
        self::write($data);
    }

    public static function forget(string $sku): void
    {
        $key = self::key($sku);
        $data = self::read();
        if ($key !== '' && isset($data[$key])) {
            unset($data[$key]);
            self::write($data);
        }
    }

    public static function has(string $sku): bool
    {
        $key = self::key($sku);

        return $key !== '' && isset(self::read()[$key]);
    }
}
