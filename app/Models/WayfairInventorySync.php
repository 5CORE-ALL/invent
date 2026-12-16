<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WayfairInventorySync extends Model
{
    public const TYPE_VERIFY = 'verify';

    public const TYPE_FEED = 'feed';

    protected $table = 'wayfair_inventory_syncs';

    protected $guarded = [];

    protected $casts = [
        'summary' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'export_downloaded_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(WayfairInventorySyncItem::class, 'sync_id');
    }
}
