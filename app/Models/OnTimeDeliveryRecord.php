<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnTimeDeliveryRecord extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'order_date' => 'datetime',
        'promised_ship_date' => 'datetime',
        'ship_confirm_date' => 'datetime',
        'carrier_first_scan_date' => 'datetime',
        'promised_delivery_date' => 'datetime',
        'promised_delivery_extended_date' => 'datetime',
        'actual_delivery_date' => 'datetime',
        'late_with_extension' => 'boolean',
        'raw' => 'array',
    ];
}
