<?php

namespace App\Support\Marketplace;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Units sold per SKU on eBay 1 (L30, L90 and all the sales eBay still lets us read), filled by
 * `php artisan ebay:sync-sku-sales` from the eBay orders. Shown on /listing-ebay.
 */
final class EbaySkuSales
{
    public const TABLE = 'ebay_sku_sales';

    public static function key(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    /** The table is created the first time it is needed (a deploy is git pull, not always migrate). */
    public static function ensureTable(): bool
    {
        try {
            if (! Schema::hasTable(self::TABLE)) {
                Schema::create(self::TABLE, function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->string('sku_key', 191)->unique();
                    $table->string('sku', 191);
                    $table->unsignedInteger('l30')->default(0);
                    $table->unsignedInteger('l90')->default(0);
                    $table->unsignedInteger('all_sales')->default(0);
                    $table->date('history_from')->nullable();
                    $table->timestamp('synced_at')->nullable();
                    $table->timestamps();
                });
            }

            return Schema::hasTable(self::TABLE);
        } catch (\Throwable $e) {
            Log::warning('EbaySkuSales: could not create the table', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @return array<string, array{l30: int, l90: int, all: int}> SKU key => units sold
     */
    public static function map(): array
    {
        $out = [];
        try {
            if (! Schema::hasTable(self::TABLE)) {
                return [];
            }
            foreach (DB::table(self::TABLE)->get(['sku_key', 'l30', 'l90', 'all_sales']) as $row) {
                $out[(string) $row->sku_key] = ['l30' => (int) $row->l30, 'l90' => (int) $row->l90, 'all' => (int) $row->all_sales];
            }
        } catch (\Throwable $e) {
            Log::warning('EbaySkuSales: read failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }
}
