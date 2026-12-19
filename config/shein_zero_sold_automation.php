<?php

/**
 * 0 Sold Automation for SHEIN: a SKU with no sale in 30 days and stock gets a lower SHEIN sale price (product/price/save, the
 * list price stays as the crossed-out price); it is put back when the SKU sells. See App\Services\SheinZeroSoldAutomationService.
 * SHEIN has no seller coupon API, so this is a price cut through the same promotion service the /promotions page uses. The
 * switch is stored in the settings table (shein_zero_sold_automation) and is OFF until somebody turns it on.
 */
return [
    // Default % off when the page has not saved one (1-80).
    'discount_pct' => (int) env('SHEIN_ZERO_SOLD_PCT', 5),

    // Most SKUs changed (put back + cut) in one run (each is one SHEIN price call); the rest wait for the next run.
    'max_per_run' => 100,

    // SKUs per promotion call inside a run.
    'push_chunk' => 25,

    // How long a cut runs before shein:promo-expire puts the old price back. The automation keeps extending it while the
    // SKU stays 0 sold, so a stopped job can never leave a cut behind for long.
    'promo_days' => 3,

    // A cut with less than this left is extended while the SKU is still 0 sold (nothing is sent to SHEIN for that).
    'renew_hours' => 30,

    // Orders come from shein_daily_data (synced 3x a day). Nothing is cut when the newest order is older than this.
    'max_order_data_age_hours' => 36,

    // The "live" price comes from shein_pricing_prices (synced daily). Nothing is cut when that sync is older than this.
    'max_price_data_age_hours' => 30,

    // Skip a SKU when the cut price x take-home would not cover LP + Ship.
    'skip_below_cost' => true,

    // A price somebody saved after our cut: leave the SKU alone this long.
    'external_change_hours' => 24,

    // After a rejected price, wait this long before trying the SKU again.
    'fail_cooldown_minutes' => 30,

    // Switching the automation OFF puts every price it cut back.
    'restore_when_off' => true,

    // Lock of one run.
    'lock_seconds' => 1800,
];
