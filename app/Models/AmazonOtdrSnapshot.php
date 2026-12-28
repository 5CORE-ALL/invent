<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AmazonOtdrSnapshot extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'snapshot_date' => 'date',
        'unit_from' => 'date',
        'unit_to' => 'date',
        'shipment_from' => 'date',
        'shipment_to' => 'date',
        'unit_rate' => 'float',
        'unit_target' => 'float',
        'shipment_rate' => 'float',
        'raw' => 'array',
    ];
}
