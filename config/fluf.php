<?php

/**
 * Vinted / Depop sales reach this app as Shopify orders created by the Fluf app (a Shopify
 * app, not something this code calls). Fluf's own login / subscription / store connection can
 * only be fixed inside Fluf, so these thresholds drive health checks that tell us when Fluf
 * stops delivering. See App\Services\Support\FlufSyncHealth.
 */
return [

    // Whole days without a new tagged Shopify order before a WARNING is raised. Silence alone is not
    // proof of an outage (Vinted had a genuine 15-day gap in Nov 2026), so it is only a warning.
    'silent_days' => [
        'depop' => (int) env('FLUF_SILENT_DAYS_DEPOP', 5),
        'vinted' => (int) env('FLUF_SILENT_DAYS_VINTED', 7),
    ],

    // CRITICAL when the Depop sales export is newer than the newest Depop-tagged Shopify order by more
    // than this many days (Fluf and Depop can disagree on a sale date by a day or two).
    'proof_gap_days' => (int) env('FLUF_PROOF_GAP_DAYS', 2),

    // fluf:sync-sales runs hourly; no successful run for this long = scheduler / command problem.
    'sync_stale_minutes' => (int) env('FLUF_SYNC_STALE_MINUTES', 150),

    // shopify:sync-orders feeds shopify_raw_orders. If the newest order there is older than this,
    // the Shopify side (token expired, API down, sync not running) is the problem, not Fluf.
    'shopify_stale_hours' => (int) env('FLUF_SHOPIFY_STALE_HOURS', 30),

    // Consecutive failed sync runs before "repeated failures" fires.
    'max_consecutive_failures' => (int) env('FLUF_MAX_CONSECUTIVE_FAILURES', 3),

    // Window used to compare Shopify orders against the sales tables.
    'reconcile_days' => (int) env('FLUF_RECONCILE_DAYS', 14),

    // Comma separated e-mail addresses. Empty = log + cron-monitor failure only.
    'alert_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('FLUF_ALERT_EMAILS', ''))))),

    // Same alert is e-mailed at most once per this many minutes.
    'alert_cooldown_minutes' => (int) env('FLUF_ALERT_COOLDOWN_MINUTES', 720),

    // FLUF developer API (fluf:sync-orders). Token: FLUF > More > Developers (fluf_pat_...).
    'api' => [
        'base_url' => env('FLUF_API_BASE_URL', 'https://fluf.io/wp-json/fc/api/v1'),
        'token' => env('FLUF_API_TOKEN'),
        // Which Shopify store receives the orders ('main' = SHOPIFY_STORE_URL).
        'shopify_store' => env('FLUF_SHOPIFY_STORE', 'main'),
        'create_shopify_orders' => (bool) env('FLUF_CREATE_SHOPIFY_ORDERS', true),
        'import_to_app' => (bool) env('FLUF_IMPORT_TO_APP', true),
        // Minutes to wait before creating a Shopify order, so FLUF's own Shopify mirror can land first.
        'shopify_delay_minutes' => (int) env('FLUF_SHOPIFY_DELAY_MINUTES', 30),
        // Channels this app already receives through its own marketplace integration.
        'skip_channels' => array_values(array_filter(array_map('trim', explode(',', (string) env('FLUF_SKIP_CHANNELS', 'ebay,tiktok,tiktokshop,tiktok_shop,amazon,shopify'))))),
    ],
];
