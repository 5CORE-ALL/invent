<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Per-account state of the Shopify coupon automation: the ON/OFF switch (default OFF) and the evidence the strict L30 gate
 * relies on (when the sales ledger was last refreshed COMPLETELY, when the coupons were last reconciled). One row per account.
 */
class ShopifyCouponAccountState extends Model
{
    protected $table = 'shopify_coupon_account_states';

    protected $guarded = [];

    protected $casts = [
        'automation_enabled' => 'boolean',
        'automation_changed_at' => 'datetime',
        'sales_refreshed_at' => 'datetime',
        'sales_refresh_attempted_at' => 'datetime',
        'sales_refresh_ok' => 'boolean',
        'reconcile_started_at' => 'datetime',
        'reconcile_finished_at' => 'datetime',
        'reconcile_ok_at' => 'datetime',
        'reconcile_ok' => 'boolean',
        'reconcile_summary' => 'array',
    ];

    public static function tableExists(): bool
    {
        // A direct probe instead of information_schema: it also sees the table when it is session-scoped, and reports a missing migration as false.
        try {
            self::query()->limit(1)->get(['id']);

            return true;
        } catch (QueryException) {
            return false;
        }
    }

    /** The row for an account (created OFF on first use). Never touches another account's row. */
    public static function forAccount(string $account): self
    {
        return self::query()->firstOrCreate(['account' => $account], ['automation_enabled' => false, 'consecutive_failures' => 0]);
    }
}
