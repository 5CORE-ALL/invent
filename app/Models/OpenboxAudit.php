<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit report for an OB Warehouse listing. Append-only: reports are never edited or deleted,
 * so the full audit history is always preserved.
 */
class OpenboxAudit extends Model
{
    protected $table = 'openbox_audits';

    /** Only Ritu may submit audits (her inventory mailbox and her personal login, same as TaskPolicy). */
    public const AUDITOR_EMAILS = [
        'inventory@5core.com',
        'ritu.kaur013@gmail.com',
    ];

    public static function canAudit($user): bool
    {
        return $user && in_array(strtolower(trim((string) $user->email)), self::AUDITOR_EMAILS, true);
    }

    /** Checklist every audit starts with (number => question). Custom questions are numbered after these. */
    public const DEFAULT_QUESTIONS = [
        1 => 'Was the listing completed correctly?',
        2 => 'Was the price set correctly?',
        3 => 'Was the price reduced by 10% after 7 days, as required?',
    ];

    protected $fillable = [
        'submission_token', 'sku', 'source', 'row_id', 'auditor_id', 'auditor_name',
        'items', 'yes_count', 'no_count', 'remarks', 'audited_at',
    ];

    protected $casts = [
        'items' => 'array',
        'yes_count' => 'integer',
        'no_count' => 'integer',
        'audited_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // history is permanent: refuse any update or delete
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
