<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One emailed form link for one supplier. The supplier can submit it exactly once
 * (submitted_at is set on the first submit and the link is locked from then on).
 */
class SupplierFormRequest extends Model
{
    protected $table = 'supplier_form_requests';

    protected $fillable = [
        'token', 'supplier_id', 'supplier_name', 'supplier_email', 'form_key',
        'created_by', 'sent_at', 'submitted_at', 'submitted_ip', 'data', 'applied_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'submitted_at' => 'datetime',
        'applied_at' => 'datetime',
        'data' => 'array',
    ];
}
