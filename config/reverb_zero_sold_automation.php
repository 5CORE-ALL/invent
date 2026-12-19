<?php

/**
 * 0 Sold Automation for Reverb: a SKU with no sale in 30 days and stock gets a lower listing price (the same price call the
 * Sprc Dil push uses); the old price is put back when the SKU sells. Reverb listing prices have no end date, so the cut SKUs
 * are remembered (old price, cut price) on reverb_view_data and are put back by this job. See
 * App\Services\ReverbZeroSoldAutomationService. The switch is stored in the settings table (reverb_zero_sold_automation) and
 * is OFF until somebody turns it on.
 */
return [
    // Default % off when the page has not saved one (1-80).
    'discount_pct' => (int) env('REVERB_ZERO_SOLD_PCT', 5),

    // Most SKUs changed (put back + cut) in one run (each is one Reverb price call); the rest wait for the next run.
    'max_per_run' => 100,

    // Days of orders that count as "sold".
    'sold_days' => 30,

    // Sales come from reverb_products.r_l30 (daily fetch) and reverb_order_metrics. Nothing is cut when reverb_products was not
    // refreshed for this long (it also holds the live price a cut starts from).
    'max_data_age_hours' => 36,

    // Skip a SKU when the cut price x take-home would not cover LP + Ship.
    'skip_below_cost' => true,

    // A price somebody changed after our cut: leave the SKU alone this long.
    'external_change_hours' => 24,

    // After a rejected price, wait this long before trying the SKU again.
    'fail_cooldown_minutes' => 30,

    // Switching the automation OFF puts every cut price back (a Reverb price has no end date of its own).
    'restore_when_off' => true,

    // Lock of one run.
    'lock_seconds' => 1800,

    // Pause between two Reverb price calls (ms).
    'sleep_ms' => 300,
];
