<?php

return [
    /*
     | Master switch for the SCHEDULED eBay relist reconciliation (hourly incremental + daily full).
     | Off by default so a deploy never starts writing on its own: review a production
     | `ebay:reconcile-campaign-ads --dry-run` first, then set EBAY_RECONCILE_SCHEDULE_ENABLED=true and
     | run `php artisan config:cache`. Manual runs and the dashboard's "Run now" are not affected.
     */
    'schedule_enabled' => filter_var(env('EBAY_RECONCILE_SCHEDULE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
     | A campaign row whose listing is gone and whose ad eBay reports as ARCHIVED / absent is a dead mirror of an ad
     | that no longer exists. For PAUSED / ENDED campaigns the reconciler retires such rows on its own (audited,
     | restorable). For a campaign that is RUNNING it only does so when this switch is on: the campaign itself is never
     | touched either way (the reconciler never writes to eBay), only the stale database row of the archived ad.
     | Off by default: a RUNNING campaign row is only ever flagged until a person has approved the rule.
     */
    'retire_dead_ads_of_running_campaigns' => filter_var(env('EBAY_RECONCILE_RETIRE_DEAD_RUNNING', false), FILTER_VALIDATE_BOOLEAN),

    /*
     | A "no campaign" placeholder of a listing that is not live is only retired after it has not been touched for this
     | many days, so a listing that was just ended (or a sync that is still catching up) is never raced.
     */
    'placeholder_grace_days' => (int) env('EBAY_RECONCILE_PLACEHOLDER_GRACE_DAYS', 3),

    /*
     | Max live eBay membership checks (read-only GETs) one run may make. The rest is picked up by the next run
     | (open review items are always in scope), so a first run over a big backlog finishes over a few hours.
     */
    'verify_budget' => [
        'full' => (int) env('EBAY_RECONCILE_VERIFY_BUDGET_FULL', 1500),
        'incremental' => (int) env('EBAY_RECONCILE_VERIFY_BUDGET_INCREMENTAL', 250),
    ],
];
