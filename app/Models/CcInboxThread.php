<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A marketplace conversation waiting for a reply (see MarketplaceInboxService).
 */
class CcInboxThread extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_CLOSED = 'closed';

    protected $table = 'cc_inbox_threads';

    protected $fillable = [
        'channel_id',
        'marketplace',
        'thread_key',
        'status',
        'customer_name',
        'customer_ref',
        'subject',
        'entity_ref',
        'entity_label',
        'topic',
        'preview',
        'waiting_since',
        'last_message_at',
        'meta',
        'last_seen_at',
        'replied_at',
        'replied_by_user_id',
        'replied_by_name',
    ];

    protected $casts = [
        'channel_id' => 'integer',
        'meta' => 'array',
        'waiting_since' => 'datetime',
        'last_message_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'replied_at' => 'datetime',
        'replied_by_user_id' => 'integer',
    ];
}
