<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sale recorded from the Open Box godown page ("+ Sales"). */
class OpenboxSale extends Model
{
    protected $table = 'openbox_sales';

    protected $fillable = ['sku', 'sale_value', 'sold_by', 'sold_at'];

    protected $casts = [
        'sale_value' => 'float',
        'sold_at' => 'datetime',
    ];
}
