<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpenboxInventory extends Model
{
    public const SKU_SUFFIX = ' OPENBOX';
    public const WAREHOUSE_ID = 2;

    protected $table = 'openbox_inventories';

    protected $fillable = [
        'sku',
        'base_sku',
        'quantity',
        'warehouse_id',
        'reason',
        'approved_by',
        'approved_at',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** "ABC-1" or "ABC-1 OPENBOX" -> "ABC-1 OPENBOX" */
    public static function makeSku(string $baseSku): string
    {
        return self::baseFromSku($baseSku) . self::SKU_SUFFIX;
    }

    /** Strip an existing OPENBOX suffix so it is never applied twice. */
    public static function baseFromSku(string $sku): string
    {
        return trim(preg_replace('/[\s\-_]*OPEN[\s\-_]?BOX$/iu', '', trim($sku)));
    }
}
