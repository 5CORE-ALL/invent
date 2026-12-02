<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudioPostTarget extends Model
{
    protected $table = 'social_studio_post_targets';

    protected $fillable = [
        'post_id', 'account_id', 'platform', 'status', 'external_id', 'permalink', 'error', 'published_at',
    ];

    protected $casts = ['published_at' => 'datetime'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(StudioPost::class, 'post_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAccount::class, 'account_id');
    }
}
