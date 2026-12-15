<?php

return [

    /*
    | Automatic Wayfair price-file upload.
    | Prices come from the existing Wayfair pricing page (S PRC / sprice).
    | Credentials and URLs are never hard-coded.
    */

    'enabled' => filter_var(env('WAYFAIR_UPLOAD_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    // browser | api | sftp | mock
    // browser is the Partner Home path. api/sftp stay inactive until their URLs are set.
    // mock is for PHPUnit only.
    'mode' => env('WAYFAIR_UPLOAD_MODE', 'browser'),

    'portal_url' => env('WAYFAIR_PORTAL_URL', 'https://partners.wayfair.com'),

    // Partner Home → Pricing Home → New Cost Change → Select Products.
    // The projectId changes every time a new cost-change project is started.
    'upload_url' => env('WAYFAIR_UPLOAD_URL', ''),

    // Exported "Export Product Spreadsheet". Import Product Spreadsheet expects this workbook.
    // Only the New Base Cost column (BaseCost) is written. Pre-filled columns stay as exported.
    'template' => env('WAYFAIR_COST_CHANGE_TEMPLATE', resource_path('wayfair/cost-change-template.xlsx')),

    // Build the upload from the newest Partner Home export (fresh Current Base Cost / MAP / status) when it is
    // younger than export_max_age_hours; otherwise from the bundled template.
    'use_latest_export' => filter_var(env('WAYFAIR_USE_LATEST_EXPORT', true), FILTER_VALIDATE_BOOLEAN),
    'export_max_age_hours' => (int) env('WAYFAIR_EXPORT_MAX_AGE_HOURS', 36),

    /*
    | Automatic submission. After the spreadsheet is imported the browser job starts a NEW cost-change project,
    | removes the rows Wayfair flags (above MAP, change over the allowed limit), then Confirm Details -> Review ->
    | Schedule, so the prices really change on Wayfair. Without it the file only lands in a draft.
    */
    'auto_submit' => [
        'enabled' => filter_var(env('WAYFAIR_AUTO_SUBMIT', true), FILTER_VALIDATE_BOOLEAN),
        // Do everything except the final Schedule click (used to test against the live portal).
        'dry_run' => filter_var(env('WAYFAIR_AUTO_SUBMIT_DRY_RUN', false), FILTER_VALIDATE_BOOLEAN),
        'new_change_url' => env('WAYFAIR_NEW_COST_CHANGE_URL', 'https://partners.wayfair.com/d/pricing-home/cost-changes/select-change'),
        'reason' => env('WAYFAIR_COST_CHANGE_REASON', 'Neutral Base Cost'),
        // Leave the date at Wayfair's default (ASAP).
        'skip_above_map' => filter_var(env('WAYFAIR_SKIP_ABOVE_MAP', true), FILTER_VALIDATE_BOOLEAN),
        // If more than this share of imported rows is flagged by Wayfair the run stops for a human instead of submitting.
        'max_removed_percent' => (float) env('WAYFAIR_AUTO_MAX_REMOVED_PERCENT', 60),
        // Whole browser session (login, import, confirm, review, schedule). Large files need minutes.
        'process_timeout' => (int) env('WAYFAIR_AUTO_SUBMIT_TIMEOUT', 900),
    ],

    // Optional page used to read processing status after the file is accepted.
    'status_url' => env('WAYFAIR_STATUS_URL', ''),

    'username' => env('WAYFAIR_USERNAME', ''),
    'password' => env('WAYFAIR_PASSWORD', ''),

    'upload_timeout' => (int) env('WAYFAIR_UPLOAD_TIMEOUT', 120),
    'max_retries' => (int) env('WAYFAIR_UPLOAD_MAX_RETRIES', 3),
    'retry_delay' => (int) env('WAYFAIR_UPLOAD_RETRY_DELAY', 60),
    'job_timeout' => (int) env('WAYFAIR_UPLOAD_JOB_TIMEOUT', 240),
    'status_check_delay' => (int) env('WAYFAIR_STATUS_CHECK_DELAY', 180),
    'stuck_after' => (int) env('WAYFAIR_UPLOAD_STUCK_AFTER', 300),

    // Scheduler cadence for wayfair:daily-price-upload. Once a day at 12:30 AM Pacific
    // (app timezone), after the 12:00 AM S PRC push. A file identical to one already
    // queued / uploading / processing / successful is skipped.
    'schedule_cron' => env('WAYFAIR_PRICE_UPLOAD_CRON', '30 0 * * *'),
    'schedule_label' => env('WAYFAIR_PRICE_UPLOAD_LABEL', 'Daily 12:30 AM PT'),

    // Legacy once-a-day time. No longer used by the scheduler.
    'schedule_time' => env('WAYFAIR_PRICE_UPLOAD_TIME', '05:00'),

    /*
    | sprice is the calculated S PRC already shown on /wayfair-pricing.
    | It is written into New Base Cost on the Partner Home cost-change workbook.
    */
    'price_field' => env('WAYFAIR_UPLOAD_PRICE_FIELD', 'sprice'),

    /*
    | Default true: the existing Wayfair push (updatePrice / sprc-dil) sends
    | SKU prices that changed, and a no-change day must not upload.
    | Set false only if Wayfair requires the full calculated catalog every day.
    | An identical checksum is still not uploaded twice unless --force is used.
    */
    'only_changed' => filter_var(env('WAYFAIR_UPLOAD_ONLY_CHANGED', true), FILTER_VALIDATE_BOOLEAN),

    // Empty disables the guard. Example: 25 blocks a run when more than 25% of SKUs differ.
    'max_price_change_percent' => (($raw = env('WAYFAIR_MAX_PRICE_CHANGE_PERCENT')) === null || $raw === '')
        ? null
        : (float) $raw,

    // Never mark SUCCESS just because the file was submitted, unless this is turned on.
    'treat_acceptance_as_success' => filter_var(env('WAYFAIR_TREAT_UPLOAD_ACCEPTANCE_AS_SUCCESS', false), FILTER_VALIDATE_BOOLEAN),

    'queue' => env('WAYFAIR_UPLOAD_QUEUE', 'wayfair-upload'),

    // Start the dedicated wayfair-upload worker when an upload / status check is dispatched
    // (the queue:watchdog daemon is not reliable on production).
    'ensure_worker' => filter_var(env('WAYFAIR_UPLOAD_ENSURE_WORKER', true), FILTER_VALIDATE_BOOLEAN),

    // A queued file older than this is cancelled instead of uploaded (0 disables the check).
    'max_file_age_hours' => (int) env('WAYFAIR_UPLOAD_MAX_FILE_AGE_HOURS', 12),

    /*
    | Base-cost pull (wayfair:pull-base-cost).
    | Partner Home's "Export Product Spreadsheet" carries "Current Base Cost" for every product,
    | which is Wayfair's real price (no API exposes it). The browser job downloads that workbook
    | and writes it into wayfair_pricing_prices.price, the Price column on /wayfair-pricing.
    */
    'base_cost_pull' => [
        'enabled' => filter_var(env('WAYFAIR_BASE_COST_PULL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        // Empty = use WAYFAIR_UPLOAD_URL (the New Cost Change > Select Products page). That page has the
        // "Export Product Spreadsheet" button; the Pricing Home /products dashboard does not.
        'export_url' => env('WAYFAIR_EXPORT_URL', ''),
        'export_label' => env('WAYFAIR_EXPORT_LABEL', 'Export Product Spreadsheet'),
        // Twice a day: 6:00 AM PT (well after the 12:00 AM push and 12:30 AM upload, so Wayfair has processed
        // them) and 6:00 PM PT (picks up any price change made in Partner Home during the day).
        'cron' => env('WAYFAIR_BASE_COST_PULL_CRON', '0 6,18 * * *'),
        'timezone' => env('WAYFAIR_BASE_COST_PULL_TZ', 'America/Los_Angeles'),
        // Abort (unless --force) when more than this % of matched SKUs would change: a wrong export must not rewrite everything.
        'max_change_percent' => (float) env('WAYFAIR_BASE_COST_MAX_CHANGE_PERCENT', 50),
        // Skip the pull only while an upload started less than this many hours ago is still queued/processing.
        // Older ones are ignored: with no WAYFAIR_STATUS_URL an upload stays PROCESSING forever, which used to
        // block the daily pull every day (the upload runs 12:30 AM PT, the pull 6:00 AM PT).
        'upload_wait_hours' => (float) env('WAYFAIR_BASE_COST_UPLOAD_WAIT_HOURS', 4),
        'directory' => 'wayfair/exports',
        'browser_script' => env('WAYFAIR_EXPORT_SCRIPT', base_path('scripts/wayfair/export-base-cost.js')),
    ],

    'outgoing_directory' => 'wayfair/outgoing',
    'error_directory' => 'wayfair/errors',

    'node_binary' => env('WAYFAIR_NODE_BINARY', 'node'),
    'browser_script' => env('WAYFAIR_BROWSER_SCRIPT', base_path('scripts/wayfair/upload-price-file.js')),

    'selectors' => [
        'username' => env('WAYFAIR_LOGIN_USER_SELECTOR', 'input[type="email"], input[name="email"], input[name="username"]'),
        'password' => env('WAYFAIR_LOGIN_PASSWORD_SELECTOR', 'input[type="password"]'),
        'submit_login' => env('WAYFAIR_LOGIN_SUBMIT_SELECTOR', 'button[type="submit"]'),
        'file' => env('WAYFAIR_FILE_INPUT_SELECTOR', 'input[type="file"]'),
        'import_button' => env('WAYFAIR_IMPORT_BUTTON_TEXT', 'Import Product Spreadsheet'),
        'submit_upload' => env('WAYFAIR_UPLOAD_SUBMIT_SELECTOR', 'button[type="submit"]'),
    ],

    'confirmation_text' => env('WAYFAIR_UPLOAD_CONFIRMATION_TEXT', 'success,submitted,upload complete,file received,imported'),

    'sftp' => [
        'host' => env('WAYFAIR_SFTP_HOST', ''),
        'port' => (int) env('WAYFAIR_SFTP_PORT', 22),
        'username' => env('WAYFAIR_SFTP_USERNAME', ''),
        'password' => env('WAYFAIR_SFTP_PASSWORD', ''),
        'root' => env('WAYFAIR_SFTP_ROOT', '/'),
    ],

    // PHPUnit only: success | fail | permanent | auth | processing
    'mock_result' => env('WAYFAIR_UPLOAD_MOCK_RESULT', 'success'),
];
