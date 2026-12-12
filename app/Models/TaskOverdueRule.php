<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskOverdueRule extends Model
{
    protected $table = 'task_overdue_rules';

    protected $fillable = [
        'name',
        'color',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function executives(): HasMany
    {
        return $this->hasMany(TaskOverdueRuleUser::class, 'rule_id');
    }
}
