<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudioPost extends Model
{
    protected $table = 'social_studio_posts';

    protected $fillable = [
        'caption', 'link', 'media', 'overrides', 'status', 'scheduled_at', 'published_at',
        'created_by', 'created_by_name',
    ];

    protected $casts = [
        'media' => 'array',
        'overrides' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function targets(): HasMany
    {
        return $this->hasMany(StudioPostTarget::class, 'post_id');
    }

    /** @return array<string, mixed> */
    public function toStudioArray(): array
    {
        return [
            'id' => $this->id,
            'caption' => (string) $this->caption,
            'link' => $this->link,
            'media' => $this->media ?? [],
            'overrides' => $this->overrides ?? new \stdClass(),
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_by' => $this->created_by_name,
            'created_at' => $this->created_at?->toIso8601String(),
            'targets' => $this->targets->map(fn (StudioPostTarget $t) => [
                'id' => $t->id,
                'account_id' => $t->account_id,
                'platform' => $t->platform,
                'account_name' => $t->account?->account_name,
                'status' => $t->status,
                'permalink' => $t->permalink,
                'error' => $t->error,
            ])->values()->all(),
        ];
    }

    public static function nowApp(): Carbon
    {
        return Carbon::now(config('app.timezone'));
    }
}
