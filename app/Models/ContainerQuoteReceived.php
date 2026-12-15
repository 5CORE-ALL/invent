<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerQuoteReceived extends Model
{
    protected $table = 'container_quote_received';

    protected $fillable = [
        'container_number',
        'request_id',
        'source',
        'forwarder',
        'shipping_line',
        'landing_sea_port',
        'est_dt_sail',
        'pickup_charges',
        'document_charges',
        'freight',
        'total',
        'mail_text',
        'screenshot_path',
        'updated_by',
        'approved_by',
        'approved_at',
        'approval_reason',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];
}