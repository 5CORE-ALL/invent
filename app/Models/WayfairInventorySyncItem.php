<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WayfairInventorySyncItem extends Model
{
    protected $table = 'wayfair_inventory_sync_items';

    protected $guarded = [];

    protected $casts = [
        'meta' => 'array',
        'verified' => 'boolean',
        'wf_in_stock_updated_at' => 'datetime',
    ];

    public function sync(): BelongsTo
    {
        return $this->belongsTo(WayfairInventorySync::class, 'sync_id');
    }
}
