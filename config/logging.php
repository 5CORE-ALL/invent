<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;
use Monolog\Processor\PsrLogMessageProcessor;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that gets used when writing
    | messages to the logs. The name specified in this option should match
    | one of the channels defined in the "channels" configuration array.
    |
    */

    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | This option controls the log channel that should be used to log warnings
    | regarding deprecated PHP and library features. This allows you to get
    | your application ready for upcoming major versions of dependencies.
    |
    */

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Out of
    | the box, Laravel uses the Monolog PHP logging library. This gives
    | you a variety of powerful log handlers / formatters to utilize.
    |
    | Available Drivers: "single", "daily", "slack", "syslog",
    |                    "errorlog", "monolog",
    |                    "custom", "stack"
    |
    */

    'channels' => [
        'stack' => [
            'driver' => 'stack',
            'channels' => ['single'],
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 14,
            'replace_placeholders' => true,
        ],

        // 0-sold (EL30 Dil %) eBay coupon: eligibility changes, removal requests and eBay's answers.
        'ebay_zero_sold_coupon' => [
            'driver' => 'daily',
            'path' => storage_path('logs/ebay-zero-sold-coupon.log'),
            'level' => 'info',
            'days' => 60,
            'replace_placeholders' => true,
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => 'Laravel Log',
            'emoji' => ':boom:',
            'level' => env('LOG_LEVEL', 'critical'),
            'replace_placeholders' => true,
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => env('LOG_PAPERTRAIL_HANDLER', SyslogUdpHandler::class),
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
                'connectionString' => 'tls://'.env('PAPERTRAIL_URL').':'.env('PAPERTRAIL_PORT'),
            ],
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
            'facility' => LOG_USER,
            'replace_placeholders' => true,
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

        'api_responses' => [
            'driver' => 'daily',
            'path' => storage_path('logs/api_responses.log'),
            'level' => 'debug',
            'days' => 7,
        ],
        'api_errors' => [
            'driver' => 'daily',
            'path' => storage_path('logs/api_errors.log'),
            'level' => 'error',
            'days' => 14,
        ],

        'reverb_daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/reverb/reverb-' . php_sapi_name() . '.log'),
            'level' => 'debug',
            'days' => 14,
        ],
        'reverb_sync' => [
            'driver' => 'daily',
            'path' => storage_path('logs/reverb/sync-' . php_sapi_name() . '.log'),
            'level' => 'debug',
            'days' => 30,
        ],

        'fba_debug' => [
            'driver' => 'daily',
            'path' => storage_path('logs/fba_debug.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 14,
            'replace_placeholders' => true,
        ],
        'amazon_debug' => [
            'driver' => 'daily',
            'path' => storage_path('logs/amazon_debug.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 14,
            'replace_placeholders' => true,
        ],

        /*
        | shopify:sync-live-inventory — Ohio GraphQL quantities written to shopify_skus.
        | Files: storage/logs/shopify-live-inventory-YYYY-MM-DD.log
        */
        'shopify_live_inventory' => [
            'driver' => 'daily',
            'path' => storage_path('logs/shopify-live-inventory.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 30,
            'replace_placeholders' => true,
        ],

        /*
        | Proof that `php artisan schedule:run` is executing (heartbeat every minute from Kernel).
        | tail -f storage/logs/scheduler-activity-*.log
        */
        'scheduler_activity' => [
            'driver' => 'daily',
            'path' => storage_path('logs/scheduler-activity.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 14,
            'replace_placeholders' => true,
        ],

        'wayfair-upload' => [
            'driver' => 'daily',
            'path' => storage_path('logs/wayfair-upload.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 30,
            'replace_placeholders' => true,
        ],
    ],

];
