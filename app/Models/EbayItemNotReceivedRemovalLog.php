<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EbayItemNotReceivedRemovalLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ebay_item_not_received_removal_log';

    protected $guarded = ['id'];

    protected $casts = ['removed' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
