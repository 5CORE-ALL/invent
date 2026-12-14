<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A revised quote a forwarder submitted after 5Core allowed resubmission. The original quote is never overwritten. */
class ContainerQuoteResubmission extends Model
{
    protected $table = 'container_quote_resubmissions';

    protected $fillable = [
        'request_id', 'container_number', 'revision_no', 'forwarder', 'shipping_line', 'landing_sea_port',
        'est_dt_sail', 'pickup_charges', 'document_charges', 'freight', 'total',
        'previous_values', 'submitted_by', 'submitted_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];
}
