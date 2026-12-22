<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OverdueDeclaration extends Model
{
    protected $table = 'overdue_declarations';

    protected $fillable = [
        'user_id',
        'declared_on',
        'current_overdue',
        'average_overdue',
        'average_days_late',
        'average_score',
        'declaration',
    ];
}
