<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class UserIncentive extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'body',
        'additional_condition',
        'amount',
        'sort_order',
        'is_active',
        'updated_by_user_id',
        'achieved_at',
        'achieved_notified_at',
        'closed_notified_at',
        'alert_cleared_state',
        'inactive_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'achieved_at' => 'datetime',
        'achieved_notified_at' => 'datetime',
        'closed_notified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Month-by-month history: every add / edit / transfer / delete is logged (saveQuietly callers log themselves).
        static::created(fn (self $model) => \App\Support\IncentiveHistory::log($model, 'created', 'incentive added'));
        static::updated(fn (self $model) => \App\Support\IncentiveHistory::logUpdate($model));
        static::deleted(fn (self $model) => \App\Support\IncentiveHistory::log($model, 'deleted', 'incentive deleted'));

        // Restored dumps often drop AUTO_INCREMENT on id (SQLSTATE 1364).
        static::creating(function (self $model) {
            if ($model->getAttribute($model->getKeyName()) !== null) {
                return;
            }

            try {
                $col = DB::selectOne("SHOW COLUMNS FROM `{$model->getTable()}` WHERE Field = 'id'");
                $extra = strtolower((string) ($col->Extra ?? ''));
                if (str_contains($extra, 'auto_increment')) {
                    return;
                }
            } catch (\Throwable) {
                // fall through and assign manually
            }

            $model->id = ((int) (DB::table($model->getTable())->max('id') ?? 0)) + 1;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function extendRequests(): HasMany
    {
        return $this->hasMany(UserIncentiveExtendRequest::class, 'user_incentive_id');
    }
}
