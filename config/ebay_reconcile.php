<?php

return [
    /*
     | Master switch for the SCHEDULED eBay relist reconciliation (hourly incremental + daily full).
     | Off by default so a deploy never starts writing on its own: review a production
     | `ebay:reconcile-campaign-ads --dry-run` first, then set EBAY_RECONCILE_SCHEDULE_ENABLED=true and
     | run `php artisan config:cache`. Manual runs and the dashboard's "Run now" are not affected.
     */
    'schedule_enabled' => filter_var(env('EBAY_RECONCILE_SCHEDULE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];
