<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DarSkip extends Model
{
    protected $table = 'dar_skips';

    protected $fillable = [
        'user_id',
        'skip_date',
    ];

    protected $casts = [
        'skip_date' => 'date',
    ];
}
