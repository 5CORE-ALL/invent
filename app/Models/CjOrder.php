<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CjOrder extends Model
{
    protected $table = 'cj_orders';

    protected $guarded = [];

    protected $casts = [
        'is_cj_native' => 'boolean',
        'products' => 'array',
        'product_amount' => 'float',
        'order_amount' => 'float',
        'postage_amount' => 'float',
        'store_created_at' => 'datetime',
        'cj_created_at' => 'datetime',
        'paid_at' => 'datetime',
        'synced_at' => 'datetime',
    ];
}
