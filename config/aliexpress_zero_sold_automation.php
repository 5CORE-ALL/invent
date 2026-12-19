<?php

/**
 * AliExpress 0 Sold Automation (price cut for SKUs with no sale in the last 30 days).
 * See App\Services\AliexpressZeroSoldAutomationService.
 */
return [
    // Default % off the current price (1-80). Changed from the /aliexpress-pricing page.
    'discount_pct' => (int) env('ALIEXPRESS_ZERO_SOLD_PCT', 5),

    // Most SKUs changed (price cut or restored) in one run. The rest wait for the next 10-minute run.
    'max_per_run' => (int) env('ALIEXPRESS_ZERO_SOLD_MAX_PER_RUN', 200),

    // SKUs per AliExpress price call (same size as the pricing page / Sprc Dil push).
    'push_chunk' => 40,

    // Days of stored orders counted as "sold" (one day wider than L30 so the edge never cuts a SKU that sold).
    'sold_days' => 31,

    // Live read (read-only) of the most recent AliExpress orders, on top of the stored ones.
    'probe_days' => 3,
    'probe_attempts' => 2,
    'probe_page_size' => 50,
    'probe_max_pages' => 20,

    // Never cut a price below cost: price x take-home margin must stay at or above LP + Ship.
    'skip_below_cost' => true,

    // A SKU whose price changed by someone else (price push, Sprc Dil) is left alone for this long.
    'external_change_hours' => 24,

    // A SKU AliExpress rejected is not retried for this long.
    'fail_cooldown_minutes' => 30,

    // Switch OFF puts every price back (a price cut has no end date on its own).
    'restore_when_off' => true,

    'lock_seconds' => 900,
];
