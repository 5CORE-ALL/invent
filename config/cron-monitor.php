<?php

return [

    'enabled' => env('CRON_MONITOR_ENABLED', true),

    'auto_monitor' => [
        'enabled' => env('CRON_MONITOR_AUTO', true),
        'skip' => [
            'schedule:run',
            'schedule:finish',
            'schedule:work',
            'queue:work',
            'queue:listen',
            'queue:ensure-watchdog-daemon',
            'cron-monitor:*',
            'cron:run-missed',
            'storage:ensure',
            'scheduler-heartbeat',
            'clear-laravel-log',
            'crm-follow-up-reminders',
        ],
    ],

    /*
    | Recover Kernel artisan jobs that schedule:run skipped (missed minute,
    | $ist() window, or withoutOverlapping). Runs at 06:15 / 12:15 / 20:15 IST.
    */
    'miss_catchup' => [
        'skip_commands' => [
            'cron:run-missed',
            'cron-monitor:watchdog',
            'cron-monitor:cleanup',
            'queue:ensure-watchdog-daemon',
            'storage:ensure',
            'users:auto-logout',
            'tasks:execute-automated',
            'tasks:expire-missed-automated',
            'tasks:generate-daily-automated',
            'tasks:automated-health-alert',
            'sync:amazon-prices',
            'amazon:pull-pushed-prices',
            'sync:walmart-metrics-data',
            'app:update-marketplace-daily-metrics',
            'app:aliexpress-sheet-sync',
            '*sync-link-map',
            // every 10 minutes by design; a skipped tick is simply caught by the next one. cron:run-missed does not recognise the `a-b/10`
            // cron form as high-frequency and would re-run it out of schedule.
            'shopify:coupon-automation',
        ],
    ],

    'auto_watch_scheduled' => env('CRON_MONITOR_AUTO_WATCH', true),

    'thresholds' => [
        'success_min' => (float) env('CRON_MONITOR_SUCCESS_MIN', 95),
        'partial_min' => (float) env('CRON_MONITOR_PARTIAL_MIN', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Health score weights (sum should be 100)
    |--------------------------------------------------------------------------
    */
    'health_score' => [
        'cron_started' => 15,
        'api_successful' => 15,
        'fetched_records' => 15,
        'updated_records' => 15,
        'validation_passed' => 15,
        'retry_success' => 10,
        'runtime' => 10,
        'historical' => 5,
        'labels' => [
            'healthy' => 80,
            'warning' => 50,
        ],
    ],

    'validation' => [
        'require_api_data' => true,
        'require_fetched' => true,
        'require_processed' => true,
        'require_updates' => true,
        'allow_zero_when_expected_zero' => true,
        'min_update_ratio_vs_expected' => (float) env('CRON_MONITOR_MIN_UPDATE_RATIO', 0.60),
    ],

    'anomaly' => [
        'enabled' => env('CRON_MONITOR_ANOMALY_ENABLED', true),
        'update_drop_percent' => (float) env('CRON_MONITOR_ANOMALY_UPDATE_DROP', 50),
        'fetch_drop_percent' => (float) env('CRON_MONITOR_ANOMALY_FETCH_DROP', 50),
        'runtime_increase_percent' => (float) env('CRON_MONITOR_ANOMALY_RUNTIME_INCREASE', 100),
        'failure_spike_multiplier' => (float) env('CRON_MONITOR_ANOMALY_FAILURE_SPIKE', 3),
        'failure_rate_increase_percent' => (float) env('CRON_MONITOR_ANOMALY_FAILURE_RATE', 50),
        'memory_increase_percent' => (float) env('CRON_MONITOR_ANOMALY_MEMORY', 100),
        'latency_increase_percent' => (float) env('CRON_MONITOR_ANOMALY_LATENCY', 100),
        'min_baseline_updates' => (int) env('CRON_MONITOR_ANOMALY_MIN_BASELINE', 100),
    ],

    'timeouts' => [
        'default_minutes' => (int) env('CRON_MONITOR_DEFAULT_TIMEOUT', 120),
        'stale_running_minutes' => (int) env('CRON_MONITOR_STALE_RUNNING', 180),
    ],

    'watchdog' => [
        'enabled' => env('CRON_MONITOR_WATCHDOG_ENABLED', true),
        'grace_minutes' => (int) env('CRON_MONITOR_GRACE_MINUTES', 30),
        'skip_miss_schedules' => [
            'every_minute',
            'every_five_minutes',
            'every_ten_minutes',
            'every_thirty_minutes',
        ],
        'auto_unlock_stuck' => env('CRON_MONITOR_AUTO_UNLOCK_STUCK', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Intelligent retry
    |--------------------------------------------------------------------------
    */
    'retry' => [
        'max_attempts' => (int) env('CRON_MONITOR_MAX_RETRY', 3),
        'queue' => env('CRON_MONITOR_RETRY_QUEUE', 'default'),
        'retry_delay' => [
            1 => (int) env('CRON_MONITOR_RETRY_DELAY_1', 30),
            2 => (int) env('CRON_MONITOR_RETRY_DELAY_2', 120),
            3 => (int) env('CRON_MONITOR_RETRY_DELAY_3', 300),
        ],
        'recoverable_http' => [429, 500, 502, 503, 504],
        'recoverable_categories' => [
            'timeout',
            'rate_limit',
            'network',
            'database',
            'api',
        ],
        'non_recoverable_categories' => [
            'validation',
            'logic',
            'authentication',
        ],
    ],

    'locks' => [
        'enabled' => env('CRON_MONITOR_LOCKS', true),
        'ttl_seconds' => (int) env('CRON_MONITOR_LOCK_TTL', 7200),
        'prefix' => 'cron-monitor:lock:',
    ],

    /*
    | Database leases (App\Support\SchedulerLease). A running job renews its lease every
    | `heartbeat_seconds`; if it dies the lease expires after `ttl_seconds` and the next run takes over.
    | `abandoned_grace_seconds`: a `running` log whose process is gone is closed as `interrupted`.
    */
    'leases' => [
        'ttl_seconds' => (int) env('SCHEDULER_LEASE_TTL', 300),
        'heartbeat_seconds' => (int) env('SCHEDULER_LEASE_HEARTBEAT', 30),
        'abandoned_grace_seconds' => (int) env('CRON_MONITOR_ABANDONED_GRACE', 120),
        // A hung run stops being renewed after this long, so its lease expires and the next run takes over.
        'max_run_seconds' => (int) env('SCHEDULER_LEASE_MAX_RUN', 1800),
    ],

    'stuck' => [
        'enabled' => env('CRON_MONITOR_STUCK_ENABLED', true),
        'multiplier' => (float) env('CRON_MONITOR_STUCK_MULTIPLIER', 3.0),
        'min_expected_seconds' => (int) env('CRON_MONITOR_STUCK_MIN_EXPECTED', 120),
    ],

    'self_healing' => [
        'enabled' => env('CRON_MONITOR_HEALING_ENABLED', true),
        'db_reconnect' => env('CRON_MONITOR_HEAL_DB', true),
        'queue_watchdog' => env('CRON_MONITOR_HEAL_QUEUE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Chunked updates (large bid/price/inventory syncs)
    |--------------------------------------------------------------------------
    */
    'chunks' => [
        'size' => (int) env('CRON_MONITOR_CHUNK_SIZE', 50),
        'checkpoint_every' => (int) env('CRON_MONITOR_CHECKPOINT_EVERY', 1),
        // A resume checkpoint only makes sense for the SAME run (a crash a few minutes/hours ago). Older than this
        // it belongs to a different day's list, so it is ignored and the job starts from item 0. Without this a
        // checkpoint left by one failed run (e.g. eBay Under bids, offset 200, Sept 22) made every later run
        // "resume" past the end of the list and update nothing.
        'checkpoint_max_age_hours' => (int) env('CRON_MONITOR_CHECKPOINT_MAX_AGE_HOURS', 6),
        // Per-chunk DB::transaction for processQueryById (API path stays false)
        'use_db_transaction' => (bool) env('CRON_MONITOR_CHUNK_DB_TX', true),
    ],

    'dashboard' => [
        'jobs_per_page' => (int) env('CRON_MONITOR_DASHBOARD_JOBS_PER_PAGE', 50),
    ],

    'alerts' => [
        'group_window_minutes' => (int) env('CRON_MONITOR_ALERT_GROUP_MINUTES', 15),
        'flush_on_critical' => env('CRON_MONITOR_ALERT_FLUSH_CRITICAL', false),
    ],

    'retention_days' => (int) env('CRON_MONITOR_RETENTION_DAYS', 14),

    'notifications' => [
        'enabled' => env('CRON_MONITOR_NOTIFY_ENABLED', true),
        'queue' => env('CRON_MONITOR_NOTIFY_QUEUE', 'default'),
        'channels' => array_filter(array_map(
            'trim',
            explode(',', env('CRON_MONITOR_CHANNELS', 'taskmanager,database'))
        )),
        'mail' => [
            'to' => array_filter(array_map('trim', explode(',', env('CRON_MONITOR_MAIL_TO', '')))),
        ],
        'whatsapp' => [
            'to' => array_filter(array_map('trim', explode(',', env('CRON_MONITOR_WHATSAPP_TO', '')))),
        ],
        'alert_on' => [
            'failed',
            'partial_success',
            'validation_failed',
            'no_updates',
            'cron_missed',
            'runtime_exceeded',
            'timed_out',
            'stuck',
            'anomaly',
            'still_running',
            'recovered',
        ],
    ],

    'watched_jobs' => [
        // Optional overrides for Kernel-discovered jobs
    ],

];
