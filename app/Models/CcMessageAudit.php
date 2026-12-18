<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A senior's audit of the customer-care executive's messages on one channel
 * (CC Message page → Audit button).
 */
class CcMessageAudit extends Model
{
    protected $table = 'cc_message_audits';

    protected $fillable = [
        'channel_id',
        'channel',
        'auditor_user_id',
        'auditor_name',
        'executive_user_id',
        'executive_name',
        'messages_checked',
        'checks',
        'pass_count',
        'fail_count',
        'na_count',
        'score',
        'remark',
        'snapshots',
    ];

    protected $casts = [
        'checks' => 'array',
        'snapshots' => 'array',
    ];
}
