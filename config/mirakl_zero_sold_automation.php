<?php

/**
 * 0 Sold Automation for the Mirakl channels (Best Buy, Macy's): a SKU with no sale in 30 days and stock gets a Mirakl
 * discount price (strikethrough, with start and end dates); it is taken off when the SKU sells. See
 * App\Services\MiraklZeroSoldAutomationService. The switch is stored per channel and is OFF until somebody turns it on.
 */
return [
    // Default % off when the page has not saved one (1-80).
    'discount_pct' => (int) env('MIRAKL_ZERO_SOLD_PCT', 5),

    // Most SKUs changed (put back + cut) in one run; the rest wait for the next run.
    'max_per_run' => 200,

    // Offers per price file (Mirakl allows one file a minute, so the files are big).
    'push_chunk' => 300,

    // How long a discount runs. It ends on its own, so a stopped job can never leave a discount behind for long.
    'promo_days' => 3,

    // Days of orders that count as "sold".
    'sold_days' => 30,

    // A discount with less than this left is extended (sent again with a new end date) while the SKU is still 0 sold.
    'renew_hours' => 30,

    // Orders come from mirakl_daily_data (synced every 30 min). Nothing is cut when the newest order line is older.
    'max_order_data_age_hours' => 36,

    // Skip a SKU when the discount price x take-home would not cover LP + Ship.
    'skip_below_cost' => true,

    // A discount somebody else changed or removed: leave the SKU alone this long.
    'external_change_hours' => 24,

    // After a rejected price file, wait this long before trying the SKU again.
    'fail_cooldown_minutes' => 30,

    // Switching the automation OFF takes every discount it created off again.
    'restore_when_off' => true,

    'lock_seconds' => 900,

    // The live offer read (Mirakl OF21, 100 offers a page).
    'offers_page_size' => 100,
    'offers_max_pages' => 40,
];
