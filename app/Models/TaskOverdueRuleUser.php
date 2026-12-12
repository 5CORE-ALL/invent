<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskOverdueRuleUser extends Model
{
    protected $table = 'task_overdue_rule_users';

    protected $fillable = [
        'rule_id',
        'user_id',
        'allowed_days',
    ];

    protected $casts = [
        'allowed_days' => 'integer',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TaskOverdueRule::class, 'rule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
