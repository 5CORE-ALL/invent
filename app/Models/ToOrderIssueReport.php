<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ToOrderIssueReport extends Model
{
    use SoftDeletes;

    protected $table = 'to_order_issue_reports';

    protected $fillable = [
        'sku',
        'issue_text',
        'corrective_action',
        'screenshot_path',
        'video_path',
        'created_by',
        'created_by_id',
        'updated_by',
        'updated_by_id',
    ];
}
