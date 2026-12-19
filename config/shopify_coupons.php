<?php

/*
|--------------------------------------------------------------------------
| Shopify REAL coupons (discount CODES customers type at checkout)
|--------------------------------------------------------------------------
| Admin GraphQL discountCodeBasic* mutations. Entirely separate from the existing price promotions
| (ShopifyB2cPromotionService: lowered price / automatic discount) and from the price-push jobs.
|
| SAFETY: `live_writes` is OFF by default. While it is off every write (create / update / add / remove /
| activate / deactivate) is a DRY RUN that returns the exact request it WOULD send and never calls Shopify.
| Reads (scopes, coupon status, usage, variant checks) are always allowed. The automation (see 'automation' below) is the only scheduled part
| and does nothing for an account until that account's switch is turned ON.
*/
return [

    /** Stable Admin API version, pinned for the coupon feature only (Shopify: 2026-10 is the latest stable on 2026-12-19). */
    'api_version' => env('SHOPIFY_COUPON_API_VERSION', '2026-10'),

    /** Master switch for live Shopify writes. Keep false until explicitly approved. */
    'live_writes' => (bool) env('SHOPIFY_COUPONS_LIVE_WRITES', false),

    /**
     * Accounts that are part of this deployment (comma separated). Only they are scheduled, can be switched ON, and may receive a
     * write: the HTTP client refuses a mutation for any other account before it is sent. B5C is deliberately NOT here.
     */
    'deployed_accounts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHOPIFY_COUPON_DEPLOYED_ACCOUNTS', 'shopify_b2c,pls'))))),

    /**
     * LIVE-TEST SCOPE (empty = no extra restriction). JSON: {"shopify_b2c": {"codes": ["CODE"], "variants": ["gid://shopify/ProductVariant/1"]}, "pls": {...}}.
     * While set, a Shopify mutation is only sent when its account is listed, the coupon is one of the listed codes, and every variant
     * it adds or removes is one of the listed variants. Anything else is refused locally (write_guard) before any request is made.
     */
    'live_scope' => (function () {
        $j = json_decode((string) env('SHOPIFY_COUPON_LIVE_SCOPE', ''), true);

        return is_array($j) ? $j : [];
    })(),

    /** Shopify help center: one discount code can target at most 100 specific products/variants. */
    'max_items_per_coupon' => 100,

    /** Percentage bounds accepted by this app (Shopify allows 0-100%). */
    'min_percent' => 1,
    'max_percent' => 90,

    'http_timeout' => (int) env('SHOPIFY_COUPON_HTTP_TIMEOUT', 40),
    'connect_timeout' => (int) env('SHOPIFY_COUPON_CONNECT_TIMEOUT', 15),

    /** Attempts for a throttled / 429 request (safe: Shopify did not run it). Reads also retry 5xx and timeouts. */
    'retry_times' => (int) env('SHOPIFY_COUPON_RETRY_TIMES', 4),
    'retry_base_ms' => (int) env('SHOPIFY_COUPON_RETRY_BASE_MS', 1000),
    'retry_max_ms' => 15000,

    /** Scopes. write_discounts also grants read_discounts per Shopify, both are still checked explicitly. */
    'required_scopes' => ['write_discounts', 'read_discounts'],
    /** Needed only to validate variant ids / SKUs against the store before they are attached to a coupon. */
    'validation_scopes' => ['read_products'],

    /*
    | STRICT L30 = 0 RULE. A SKU may be on a managed coupon only while its own account's canonical L30 sales are exactly 0.
    | Sources (one per account, never shared): shopify_b2c -> shopify_b2c_daily_data, b5c -> shopify_b2b_daily_data
    | (the B5C store feeds the "B2B" tables), pls -> pls_sales. See ShopifyCouponSales for the exact calculation.
    | "Zero" is only believed while the ledger is demonstrably fresh; otherwise the SKU is "unavailable" (never zero).
    */
    'l30' => [
        /**
         * FRESHNESS PROOF. "Zero" is believed only while this account's sales ledger was refreshed COMPLETELY by this app's own
         * refresh (ShopifyCouponSalesRefresher) at most this many minutes ago. The ledgers' own sync only runs twice a day, and
         * their updated_at / newest order date are NOT proof (a partial or failed sync touches them, a quiet store has no new orders),
         * so they are not used as proof. Older than this => every SKU is "unavailable": nothing is enrolled, known-sold SKUs are still removed.
         * Must exceed the 10-minute schedule by a margin (default 30 = three missed cycles).
         */
        'max_refresh_age_minutes' => (int) env('SHOPIFY_COUPON_L30_MAX_REFRESH_AGE_MINUTES', 30),
        /** How long one sales snapshot is reused inside a process (read-only displays only; every write path reads fresh). */
        'snapshot_ttl_seconds' => 60,

        /**
         * The refresh re-reads recent orders through the SAME ingest code the twice-daily syncs use (nothing is recalculated):
         *  - every run fetches max(lookback_days, days since the last complete refresh + 1), so the windows chain without a gap;
         *  - the first run (or after a gap longer than bootstrap_days) fetches bootstrap_days (>= the 30-day L30 window + margin).
         */
        'refresh' => [
            'lookback_days' => (int) env('SHOPIFY_COUPON_REFRESH_LOOKBACK_DAYS', 2),
            'bootstrap_days' => (int) env('SHOPIFY_COUPON_REFRESH_BOOTSTRAP_DAYS', 35),
        ],
    ],

    /*
    | B5C SALES SOURCE. Two different systems can fill the B5C ledger (shopify_b2b_daily_data), and the app picks one at run time:
    |   business5core_api  the business5core.com B2B API (services.b5cb2b: BUSINESS5CORE_B2B_API_KEY is set)  <- production today
    |   shopify_b5c        the Shopify B5C store's orders tagged "wsaio-app" (BUSINESS_5CORE_SHOPIFY_* credentials)
    | The coupon itself lives in the Shopify B5C store, so someone must CONFIRM which source is the authoritative record of B5C
    | sales. Until this value equals the source the app really uses, B5C is "unavailable": nothing is enrolled and its automation is blocked.
    | Values: '' (not confirmed, the default) | business5core_api | shopify_b5c
    */
    'b5c' => [
        'confirmed_sales_source' => (string) env('SHOPIFY_COUPON_B5C_SALES_SOURCE', ''),
    ],

    /*
    | AUTOMATION (scheduled every 10 minutes, one independent job per account, see ShopifyCouponAutomation::SCHEDULE).
    | Per account: refresh the sales ledger -> classify every managed SKU (L30 = 0 / sold / unknown / unavailable) -> remove sold
    | SKUs, re-enrol SKUs that are L30 = 0 again, deactivate a coupon whose products all sold -> read everything back from Shopify.
    | Needs that account's automation switch ON (default OFF). Writes reach Shopify only while live_writes is true; otherwise the
    | run is a dry run that logs what it WOULD do. It never touches prices, inventory, MAP or listings, and does not read
    | "Push on Reload", eBay settings or the Promotions page.
    */
    'automation' => [
        /** A run holds a per-account lock this long at most (it self-heals if a process dies). */
        'lock_seconds' => (int) env('SHOPIFY_COUPON_AUTOMATION_LOCK_SECONDS', 900),
        /** Extra attempts for a coupon whose sync failed with a temporary error (timeout / API error / throttled / busy). Every attempt re-reads Shopify first. */
        'retries' => (int) env('SHOPIFY_COUPON_AUTOMATION_RETRIES', 2),
        'retry_sleep_ms' => (int) env('SHOPIFY_COUPON_AUTOMATION_RETRY_SLEEP_MS', 3000),
        /** The panel flags an account that is switched ON but whose last run finished longer ago than this (the scheduler skipped it). */
        'overdue_minutes' => (int) env('SHOPIFY_COUPON_AUTOMATION_OVERDUE_MINUTES', 35),
    ],
];
