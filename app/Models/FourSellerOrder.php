<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FourSellerOrder extends Model
{
    protected $table = 'fourseller_orders';

    protected $guarded = ['id'];

    protected $casts = [
        'unit_price' => 'decimal:3',
        'quantity' => 'integer',
        'create_time' => 'datetime',
        'paid_time' => 'datetime',
        'latest_ship_date' => 'datetime',
        'shipped_time' => 'datetime',
        'latest_delivery_date' => 'datetime',
        'cancel_time' => 'datetime',
        'weight' => 'decimal:3',
        'length' => 'decimal:3',
        'width' => 'decimal:3',
        'height' => 'decimal:3',
        'subtotal' => 'decimal:2',
        'total_shipping_fee' => 'decimal:2',
        'total_tax' => 'decimal:2',
        'total_discount' => 'decimal:2',
        'order_total' => 'decimal:2',
        'logistics_shipping_fee' => 'decimal:3',
    ];
}
