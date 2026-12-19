<?php

/**
 * TikTok 0 Sold Automation (TikTok 1 / TikTok 2): TT L30 = 0 puts the SKU in a "Zero sold" Product Discount
 * activity, TT L30 >= 1 takes it out. Every key can be overridden from .env.
 */
return [
    // Percent off for a 0-sold SKU.
    'discount_pct' => (float) env('TIKTOK_ZERO_SOLD_PCT', 5),

    // Max SKUs sent to TikTok per account per run (removals first). TikTok itself allows 300 per request.
    'max_per_run' => (int) env('TIKTOK_ZERO_SOLD_MAX_PER_RUN', 300),

    // Length of each "Zero sold" activity. A new one is created automatically when the last one has ended.
    'activity_days' => (int) env('TIKTOK_ZERO_SOLD_ACTIVITY_DAYS', 30),

    // Live recent-orders read (read-only). Order data in the database is fetched only once a day, so without this a SKU
    // that sold this morning would still look "0 sold". The window must be longer than the gap between two fetches.
    'probe_days' => (int) env('TIKTOK_ZERO_SOLD_PROBE_DAYS', 3),
    'probe_attempts' => (int) env('TIKTOK_ZERO_SOLD_PROBE_ATTEMPTS', 2),

    // The stored order data (tiktok_orders / tiktok2_orders) must have been fetched within this many hours, else no SKU
    // is ADDED this run (removals still run).
    'max_order_data_age_hours' => (int) env('TIKTOK_ZERO_SOLD_MAX_DATA_AGE_HOURS', 36),

    // Do not add a SKU whose discounted price would be below its cost (LP + ship). Same rule as Slab promo.
    'skip_below_cost' => (bool) env('TIKTOK_ZERO_SOLD_SKIP_BELOW_COST', true),

    // Retries for a write that TikTok rejects, and the pause after an add that still failed (minutes).
    'write_attempts' => (int) env('TIKTOK_ZERO_SOLD_WRITE_ATTEMPTS', 2),
    'fail_cooldown_minutes' => (int) env('TIKTOK_ZERO_SOLD_FAIL_COOLDOWN', 30),

    // Per-account run lock (seconds).
    'lock_seconds' => (int) env('TIKTOK_ZERO_SOLD_LOCK_SECONDS', 600),
];
