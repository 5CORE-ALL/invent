<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EbayItemNotReceivedRecord extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'transaction_date' => 'datetime',
        'estimated_delivery_date' => 'datetime',
        'handle_by_date' => 'datetime',
        'delivered_date' => 'datetime',
        'case_file_date' => 'datetime',
        'included_in_rate' => 'boolean',
        'removed' => 'boolean',
        'item_price' => 'float',
        'raw' => 'array',
    ];
}