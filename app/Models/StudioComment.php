<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudioComment extends Model
{
    protected $table = 'social_studio_comments';

    protected $fillable = [
        'account_id', 'platform', 'external_id', 'external_post_id', 'parent_external_id', 'author_name',
        'author_id', 'author_avatar', 'body', 'like_count', 'post_excerpt', 'post_url', 'is_mine',
        'is_hidden', 'status', 'reply_text', 'replied_at', 'replied_by', 'commented_at',
    ];

    protected $casts = [
        'is_mine' => 'boolean',
        'is_hidden' => 'boolean',
        'like_count' => 'integer',
        'replied_at' => 'datetime',
        'commented_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAccount::class, 'account_id');
    }

    /** @return array<string, mixed> */
    public function toStudioArray(): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'platform' => $this->platform,
            'account_name' => $this->account?->account_name,
            'author_name' => $this->author_name ?: 'Unknown',
            'author_avatar' => $this->author_avatar,
            'body' => (string) $this->body,
            'like_count' => $this->like_count,
            'post_excerpt' => $this->post_excerpt,
            'post_url' => $this->post_url,
            'is_mine' => $this->is_mine,
            'is_hidden' => $this->is_hidden,
            'is_reply' => (bool) $this->parent_external_id,
            'status' => $this->status,
            'reply_text' => $this->reply_text,
            'replied_at' => $this->replied_at?->toIso8601String(),
            'replied_by' => $this->replied_by,
            'commented_at' => $this->commented_at?->toIso8601String(),
        ];
    }
}
