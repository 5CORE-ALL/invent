<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit log of replies sent from the Customer Care inbox.
 */
class CcInboxReply extends Model
{
    protected $table = 'cc_inbox_replies';

    protected $fillable = [
        'thread_id',
        'channel_id',
        'marketplace',
        'thread_key',
        'body',
        'status',
        'response_note',
        'sent_by_user_id',
        'sent_by_name',
    ];

    protected $casts = [
        'thread_id' => 'integer',
        'channel_id' => 'integer',
        'sent_by_user_id' => 'integer',
    ];
}
