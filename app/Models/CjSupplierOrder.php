<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CjSupplierOrder extends Model
{
    protected $table = 'cj_supplier_orders';

    protected $guarded = [];

    protected $casts = [
        'created_at_source' => 'datetime',
        'paid_at' => 'datetime',
        'order_amount' => 'float',
        'refund_amount' => 'float',
        'commission' => 'float',
        'postage' => 'float',
        'item_price' => 'float',
        'sale_amount' => 'float',
        'quantity' => 'integer',
        'uploaded_at' => 'datetime',
    ];
}
