<?php

return [

    /*
    | Read-only verification of Wayfair inventory.
    |
    | Partner Home > Inventory > Export Inventory ("All Inventory") is downloaded as CSV and compared with the
    | quantity Laravel wants Wayfair to show. It never submits inventory and never changes a quantity: the only
    | write on a real (non dry-run) run is marking a row as Wayfair-confirmed when the export agrees with it.
    | The 30-minute API push (wayfair-sync-inventory) is untouched.
    */
    'verify' => [
        // Nightly schedule. Off until switched on; `php artisan wayfair:inventory-verify` always works on demand.
        'enabled' => filter_var(env('WAYFAIR_INVENTORY_VERIFY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        // After the 12:00 AM S PRC push and the 12:30 AM price upload.
        'cron' => env('WAYFAIR_INVENTORY_VERIFY_CRON', '30 2 * * *'),
        'timezone' => env('WAYFAIR_INVENTORY_VERIFY_TZ', 'America/Los_Angeles'),

        // A stored export older than this is not trusted for marking rows as confirmed.
        'max_export_age_hours' => (int) env('WAYFAIR_INVENTORY_EXPORT_MAX_AGE_HOURS', 36),
        // Refuse to compare (and to mark anything confirmed) when the export looks truncated.
        'min_rows' => (int) env('WAYFAIR_INVENTORY_MIN_ROWS', 100),
        'min_coverage_percent' => (float) env('WAYFAIR_INVENTORY_MIN_COVERAGE_PERCENT', 40),

        'retention_days' => (int) env('WAYFAIR_INVENTORY_AUDIT_RETENTION_DAYS', 90),
    ],

    'export' => [
        'url' => env('WAYFAIR_INVENTORY_EXPORT_URL', 'https://partners.wayfair.com/d/inventory/overview'),
        'directory' => 'wayfair/inventory-exports',
        'browser_script' => env('WAYFAIR_INVENTORY_EXPORT_SCRIPT', base_path('scripts/wayfair/export-inventory.js')),
        'timeout' => (int) env('WAYFAIR_INVENTORY_EXPORT_TIMEOUT', 180),
    ],

    // Record each inventory.save feed (handle, status, per-SKU errors) of the existing push. Observation only.
    'record_feeds' => filter_var(env('WAYFAIR_INVENTORY_RECORD_FEEDS', true), FILTER_VALIDATE_BOOLEAN),
];
