<?php

/**
 * TikTok 0 Sold COUPON automation (TikTok 1 / TikTok 2): a real TikTok voucher (REGULAR, all buyers, specific products) that holds
 * the products with no sale in 30 days. A product that sells, runs out of stock or goes into a price-cut activity leaves it.
 * Every key can be overridden from .env.
 */
return [
    // Percent off for a 0-sold product.
    'discount_pct' => (float) env('TIKTOK_COUPON_ZERO_SOLD_PCT', 5),

    // TikTok needs at least this much saving per voucher (US shop: USD 0.50), so the minimum spend is raised to
    // ceil(min_saving / (pct / 100)) (5 % -> USD 10). min_spend_floor is the lowest minimum spend ever sent.
    'min_saving' => (float) env('TIKTOK_COUPON_ZERO_SOLD_MIN_SAVING', 0.5),
    'min_spend_floor' => (int) env('TIKTOK_COUPON_ZERO_SOLD_MIN_SPEND', 10),

    // The shop's currency code (TikTok returns "$" when reading a coupon but wants a code when writing one).
    'currency' => (string) env('TIKTOK_COUPON_ZERO_SOLD_CURRENCY', 'USD'),

    // Length of each voucher's claim window, and how long a buyer has to use a claimed voucher.
    'claim_days' => (int) env('TIKTOK_COUPON_ZERO_SOLD_CLAIM_DAYS', 30),
    'redeem_days' => (int) env('TIKTOK_COUPON_ZERO_SOLD_REDEEM_DAYS', 30),

    // The next voucher is created (starting when this one ends) once the current one has less than this many hours left.
    'renew_hours' => (int) env('TIKTOK_COUPON_ZERO_SOLD_RENEW_HOURS', 72),

    // Seconds between "now" and the start of a new voucher (TikTok rejects a start in the past).
    'start_delay_seconds' => (int) env('TIKTOK_COUPON_ZERO_SOLD_START_DELAY', 300),

    // Claim limits of the voucher. When the total is used up, buyers can no longer claim it.
    'total_claim_limit' => (int) env('TIKTOK_COUPON_ZERO_SOLD_TOTAL_CLAIMS', 5000),
    'single_buyer_claim_limit' => (int) env('TIKTOK_COUPON_ZERO_SOLD_BUYER_CLAIMS', 1),

    // TikTok allows 1000 products per voucher.
    'max_products' => 1000,

    // Max products added or removed per account per run (removals first).
    'max_per_run' => (int) env('TIKTOK_COUPON_ZERO_SOLD_MAX_PER_RUN', 300),

    // Same safety rules as the TikTok price-cut automation (config/tiktok_zero_sold_automation.php): recent orders are read live,
    // and nothing is ADDED when the stored orders are older than this or the live read fails (removals still run).
    'max_order_data_age_hours' => (int) env('TIKTOK_COUPON_ZERO_SOLD_MAX_DATA_AGE_HOURS', 36),

    // Do not add a product whose discounted price would be below its cost (LP + ship).
    'skip_below_cost' => (bool) env('TIKTOK_COUPON_ZERO_SOLD_SKIP_BELOW_COST', true),

    'write_attempts' => (int) env('TIKTOK_COUPON_ZERO_SOLD_WRITE_ATTEMPTS', 2),

    // Per-account run lock (seconds).
    'lock_seconds' => (int) env('TIKTOK_COUPON_ZERO_SOLD_LOCK_SECONDS', 600),
];
