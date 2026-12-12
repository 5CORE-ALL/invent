<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TopDawgDataView extends Model
{
    protected $table = 'topdawg_data_views';

    protected $fillable = ['sku', 'value'];

    protected $casts = [
        'value' => 'array',
    ];

    /** Recheck the stored flag before sending a job that may predate Clear SPRICE. */
    public static function isClearedForSku(string $sku): bool
    {
        $view = static::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first(['value']);

        return !empty($view?->value['SPRICE_CLEARED']);
    }
}
