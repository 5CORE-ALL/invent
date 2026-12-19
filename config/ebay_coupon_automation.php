<?php

/**
 * Coupon Automation (eBay 1 / 2 / 3): strict 0-sold coupon, independent of Push on Reload.
 * Every value can be overridden in .env; the defaults are safe.
 */
return [
    /*
     | Live sales probe (read-only GET of the account's recent orders, Sell Fulfillment API). Its orders are added on
     | top of the page's E L30, so a sale shows up within one job run (10 min) instead of waiting for the daily
     | metrics / 3x-daily orders fetch. Window in days; it must cover the gap between two regular E L30 refreshes.
     | eBay limit: Order resource 100,000 calls/day, max 200 orders per page. One run = 1-3 calls per account.
     */
    'probe_days' => (int) env('EBAY_COUPON_PROBE_DAYS', 3),

    /*
     | The page's own E L30 (metrics / orders table) must have been refreshed within this many hours, or a "0 sold"
     | reading cannot be trusted. Then NOTHING is added (removals still run: an E L30 of 1+ is safe to act on).
     */
    'max_base_age_hours' => (int) env('EBAY_COUPON_MAX_BASE_AGE_HOURS', 36),

    /* Retry of temporary API / network failures (HTTP 429 / 5xx, timeouts) and the pause between tries. */
    'retry_times' => (int) env('EBAY_COUPON_RETRY_TIMES', 3),
    'retry_ms' => (int) env('EBAY_COUPON_RETRY_MS', 400),

    /* SKUs sent to eBay per account per run (removals first). The rest wait for the next run. */
    'max_per_run' => (int) env('EBAY_COUPON_MAX_PER_RUN', 120),

    /* Account-level run lock, seconds (a crashed run frees it after this). */
    'lock_seconds' => (int) env('EBAY_COUPON_LOCK_SECONDS', 1500),
];
