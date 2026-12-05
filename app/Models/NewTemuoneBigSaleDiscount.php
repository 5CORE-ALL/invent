<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Big Sale discount of one SKU on /new-temuone.
 *
 * Status (what the "Big Sale Running" column shows):
 *  - stopped      switched off
 *  - not_applied  saved here but Temu never enrolled it (never sent, or Temu has no open Big Sale)
 *  - failed       Temu refused it (not eligible / quantity too low / ...), reason in temu_message
 *  - running      Temu enrolled it and today is inside the period
 *  - scheduled    Temu enrolled it, period not started
 *  - ended        Temu enrolled it, period is over
 * Only running / scheduled count as "active". "Running" is never shown for something Temu did not enroll.
 */
class NewTemuoneBigSaleDiscount extends Model
{
    public const TEMU_ENROLLED = 'enrolled';

    public const TEMU_FAILED = 'failed';

    public const TEMU_SKIPPED = 'skipped';

    protected $table = 'new_temuone_big_sale_discounts';

    protected $fillable = [
        'sku', 'discount_pct', 'start_date', 'end_date', 'is_active', 'applied_by', 'applied_at',
        'temu_status', 'temu_activity_id', 'temu_goods_id', 'temu_message', 'temu_applied_at',
    ];

    protected $casts = [
        'discount_pct' => 'float',
        'is_active' => 'boolean',
        'applied_at' => 'datetime',
        'temu_applied_at' => 'datetime',
    ];

    public static function statusFor(bool $isActive, string $start, string $end, ?Carbon $today = null, ?string $temuStatus = null): string
    {
        if (! $isActive) {
            return 'stopped';
        }
        if ($temuStatus === self::TEMU_FAILED || $temuStatus === self::TEMU_SKIPPED) {
            return 'failed';
        }
        if ($temuStatus !== self::TEMU_ENROLLED) {
            return 'not_applied';
        }
        $today = ($today ?? Carbon::today())->toDateString();
        if ($today < $start) {
            return 'scheduled';
        }
        if ($today > $end) {
            return 'ended';
        }

        return 'running';
    }

    /** @return array<string, mixed> */
    public function toRowFields(?Carbon $today = null): array
    {
        $start = Carbon::parse($this->getRawOriginal('start_date'))->toDateString();
        $end = Carbon::parse($this->getRawOriginal('end_date'))->toDateString();
        $temu = $this->getAttribute('temu_status');
        $status = self::statusFor((bool) $this->is_active, $start, $end, $today, $temu ? (string) $temu : null);

        return [
            'bs_discount' => (float) $this->discount_pct,
            'bs_start' => $start,
            'bs_end' => $end,
            'bs_active' => in_array($status, ['running', 'scheduled'], true),
            'bs_status' => $status,
            'bs_temu_status' => $temu ? (string) $temu : null,
            'bs_temu_message' => $this->getAttribute('temu_message'),
            'bs_temu_activity' => $this->getAttribute('temu_activity_id'),
        ];
    }
}
