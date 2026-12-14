<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ToOrderIssueReportHistory extends Model
{
    protected $table = 'to_order_issue_report_histories';

    protected $fillable = [
        'report_id',
        'sku',
        'action',
        'changes',
        'user_name',
        'user_id',
    ];

    protected $casts = [
        'changes' => 'array',
    ];
}
