<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sale recorded from the Open Box godown page ("+ Sales"). */
class OpenboxSale extends Model
{
    protected $table = 'openbox_sales';

    protected $fillable = [
        'sku', 'channel', 'quantity', 'sale_value', 'margin_pct', 'lp', 'ship', 'profit', 'gpft', 'groi', 'sold_by', 'sold_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'sale_value' => 'float',
        'margin_pct' => 'float',
        'lp' => 'float',
        'ship' => 'float',
        'profit' => 'float',
        'gpft' => 'float',
        'groi' => 'float',
        'sold_at' => 'datetime',
    ];
}
