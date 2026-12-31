<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EbayLateShipmentRecord extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'transaction_date' => 'datetime',
        'payment_cleared_date' => 'datetime',
        'handle_by_date' => 'datetime',
        'first_scan_date' => 'datetime',
        'tracking_upload_date' => 'datetime',
        'max_estimated_delivery_date' => 'datetime',
        'delivery_scan_date' => 'datetime',
        'tracking_late' => 'boolean',
        'buyer_late' => 'boolean',
        'counted' => 'boolean',
        'handling_missed' => 'boolean',
        'raw' => 'array',
    ];
}