<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Big Sale discount of one SKU on /new-temuone.
 *
 * Status: running (switched on, today inside the period), scheduled (switched on, period not started),
 * ended (period is over), stopped (switched off). running / scheduled count as "active", ended / stopped as "inactive".
 */
class NewTemuoneBigSaleDiscount extends Model
{
    protected $table = 'new_temuone_big_sale_discounts';

    protected $fillable = [
        'sku', 'discount_pct', 'start_date', 'end_date', 'is_active', 'applied_by', 'applied_at',
    ];

    protected $casts = [
        'discount_pct' => 'float',
        'is_active' => 'boolean',
        'applied_at' => 'datetime',
    ];

    public static function statusFor(bool $isActive, string $start, string $end, ?Carbon $today = null): string
    {
        if (! $isActive) {
            return 'stopped';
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

    /** @return array{bs_discount: float, bs_start: string, bs_end: string, bs_active: bool, bs_status: string} */
    public function toRowFields(?Carbon $today = null): array
    {
        $start = Carbon::parse($this->getRawOriginal('start_date'))->toDateString();
        $end = Carbon::parse($this->getRawOriginal('end_date'))->toDateString();
        $status = self::statusFor((bool) $this->is_active, $start, $end, $today);

        return [
            'bs_discount' => (float) $this->discount_pct,
            'bs_start' => $start,
            'bs_end' => $end,
            'bs_active' => in_array($status, ['running', 'scheduled'], true),
            'bs_status' => $status,
        ];
    }
}
