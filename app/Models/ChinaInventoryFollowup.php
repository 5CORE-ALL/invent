<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChinaInventoryFollowup extends Model
{
    protected $table = 'china_inventory_followups';

    protected $fillable = [
        'supplier', 'container_no', 'forwarder', 'sku', 'qty', 'created_by',
        'received_at', 'received_by', 'received_remarks',
    ];

    protected $casts = ['received_at' => 'datetime'];
}
