<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CjVariant extends Model
{
    protected $table = 'cj_variants';

    protected $guarded = [];

    protected $casts = [
        'sell_price' => 'float',
        'stock_areas' => 'array',
        'stock_synced_at' => 'datetime',
        'listed_synced_at' => 'datetime',
    ];
}
