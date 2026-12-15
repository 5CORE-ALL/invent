<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WayfairPricingPrice extends Model
{
    use HasFactory;

    protected $table = 'wayfair_pricing_prices';

    public const STOCK_SOURCE_PUSHED = 'pushed';

    public const STOCK_SOURCE_SHEET = 'sheet';

    public const STOCK_SOURCE_WAYFAIR = 'wayfair';

    protected $fillable = [
        'sku',
        'price',
        'wayfair_stock',
        'wayfair_stock_source',
        'wayfair_stock_synced_at',
    ];

    /** True when the stock value came from Wayfair itself (a sheet or an API read), not from our own push. */
    public static function stockSourceIsConfirmed(?string $source): bool
    {
        return in_array($source, [self::STOCK_SOURCE_SHEET, self::STOCK_SOURCE_WAYFAIR], true);
    }

    protected $casts = [
        'price'          => 'decimal:2',
        'wayfair_stock'  => 'integer',
    ];

    /**
     * wayfair_pricing_prices.id is not AUTO_INCREMENT in this database.
     */
    public static function upsertBySku(string $sku, array $attrs = []): self
    {
        $sku = trim($sku);
        $row = static::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
            ->first();

        if (! $row) {
            $row = new static();
            $row->id = ((int) static::query()->max('id')) + 1;
            $row->sku = $sku;
            $row->price = 0;
            $row->wayfair_stock = 0;
        }

        foreach ($attrs as $key => $value) {
            if ($key === 'id') {
                continue;
            }
            $row->{$key} = $value;
        }

        $row->save();

        return $row;
    }
}
