<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One sale reported by the FLUF API (GET /orders).
 */
class FlufOrder extends Model
{
    protected $table = 'fluf_orders';

    protected $guarded = [];

    protected $casts = [
        'items' => 'array',
        'raw' => 'array',
        'shipped' => 'boolean',
        'delivered' => 'boolean',
        'refunded' => 'boolean',
        'sold_at' => 'datetime',
        'shopify_pushed_at' => 'datetime',
        'app_synced_at' => 'datetime',
        'total' => 'float',
        'items_total' => 'float',
        'shipping' => 'float',
        'fees' => 'float',
    ];
}
