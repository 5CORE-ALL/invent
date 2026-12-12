<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NeweggDataView extends Model
{
    use HasFactory;

    protected $table = 'newegg_data_views';

    protected $fillable = [
        'sku',
        'value',
    ];

    protected $casts = [
        'value' => 'array',
    ];

    /** A manual Increase applies only to the exact S PRC that was saved. */
    public static function isSavedIncrease(array $values, float $price): bool
    {
        $amount = round($price, 2);

        return $amount > 0
            && round((float) ($values['SPRICE'] ?? 0), 2) === $amount
            && round((float) ($values['SPRICE_INCREASE'] ?? 0), 2) === $amount;
    }
}
