<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingLabelPurchase extends Model
{
    protected $table = 'shipping_label_purchases';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'float',
        'cheapest_amount' => 'float',
        'weight_oz' => 'float',
    ];
}
