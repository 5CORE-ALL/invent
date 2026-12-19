<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAccountState;
use App\Models\ShopifyCouponAuditLog;
use App\Models\ShopifyCouponItem;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The scheduled Shopify coupon reconciliation, one INDEPENDENT job per account (B2C, PLS, B5C), every 10 minutes, 24/7.
 *
 *   per account:  lock -> refresh THAT account's sales ledger -> for every managed, confirmed coupon:
 *                 read it from Shopify, remove SKUs that sold (L30 >= 1), re-enrol SKUs that are L30 = 0 again (no flag needed),
 *                 hold everything whose L30 is unknown / stale, deactivate a coupon whose products all sold (and revive it when
 *                 an L30 = 0 SKU comes back) -> read every change back from Shopify -> record the result.
 *
 * Guarantees: needs the account's switch ON (default OFF); writes reach Shopify only while shopify_coupons.live_writes is true
 * (otherwise a dry run that logs the plan); one account failing never touches another; overlapping runs of one account are
 * impossible (cache lock + the scheduler's own overlap guard); temporary Shopify failures are retried and every retry re-reads
 * Shopify first. It never touches prices, inventory, MAP or listings, and reads neither "Push on Reload", eBay settings nor
 * the Promotions page.
 */
class ShopifyCouponAutomation
{
    /** The cron slot of each account's job (Console\Kernel reads this). Distinct minutes, every 10 minutes. */
    public const SCHEDULE = [
        ShopifyCouponAccounts::B2C => '3-59/10',
        ShopifyCouponAccounts::PLS => '6-59/10',
        ShopifyCouponAccounts::B5C => '9-59/10',
    ];

    public const EVENT_PREFIX = 'shopify-coupon-automation-';

    /** Kinds of failure that are temporary: the coupon sync is repeated (it re-reads Shopify first, so a repeat can never double-apply). */
    private const RETRYABLE = [ShopifyCouponException::TIMEOUT, ShopifyCouponException::API_ERROR, ShopifyCouponException::THROTTLED, ShopifyCouponException::DUPLICATE];

    /** @var (\Closure(int): void)|null test seam */
    private static ?\Closure $sleeper = null;

    /** @param  (\Closure(int): void)|null  $sleeper microseconds */
    public static function useSleeper(?\Closure $sleeper): void
    {
        self::$sleeper = $sleeper;
    }

    public function __construct(
        private readonly ShopifyCouponService $service,
        private readonly ShopifyCouponSalesRefresher $refresher,
        private readonly ShopifyCouponSales $sales,
    ) {
    }

    /**
     * Why this account must not be automated at all right now (empty = ready). Local checks only, no Shopify request:
     *  - its own store credentials are not configured (production today: B5C has none, so nothing could be changed there anyway);
     *  - for B5C, the authoritative sales source is unconfirmed or differs from the one the app reads (see config shopify_coupons.b5c).
     *
     * @return list<string>
     */
    public function blockers(string $account): array
    {
        ShopifyCouponAccounts::assertValid($account);
        $b = [];
        if (! ShopifyCouponAccounts::isDeployed($account)) {
            $b[] = ShopifyCouponAccounts::label($account).' is not part of this deployment (shopify_coupons.deployed_accounts)';
        }
        if (! ShopifyCouponAccounts::credentialsConfigured($account)) {
            $b[] = ShopifyCouponAccounts::label($account).' store credentials are not configured, so its coupons cannot be read or changed';
        }

        return array_merge($b, ShopifyCouponSales::sourceProblems($account));
    }

    public static function eventName(string $account): string
    {
        return self::EVENT_PREFIX.$account;
    }

    // ------------------------------------------------------------------------------------------------------------
    // the run
    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param  array{execute?: bool, actor?: string}  $opts  execute=false is a read-only PREVIEW (no refresh, no state written, honours live_writes=false)
     * @return array<string, mixed>
     */
    public function run(string $account, array $opts = []): array
    {
        ShopifyCouponAccounts::assertValid($account);
        if (empty($opts['execute'])) {
            // a preview must not write, whatever live_writes says
            return $this->service->dryRunOnly(fn () => $this->doRun($account, $opts));
        }

        return $this->doRun($account, $opts);
    }

    /** @param  array{execute?: bool, actor?: string}  $opts @return array<string, mixed> */
    private function doRun(string $account, array $opts): array
    {
        $execute = ! empty($opts['execute']);
        $actor = (string) ($opts['actor'] ?? ($execute ? 'scheduler' : 'preview'));
        $label = ShopifyCouponAccounts::label($account);

        if (! ShopifyCouponAccountState::tableExists()) {
            return ['ok' => false, 'account' => $account, 'status' => 'failed', 'message' => $label.': the coupon automation tables are not installed (run the migration).'];
        }
        $state = ShopifyCouponAccountState::forAccount($account);
        if ($execute && ! $state->automation_enabled) {
            return ['ok' => true, 'account' => $account, 'status' => 'skipped_off', 'message' => $label.': automation is OFF, nothing was done.'];
        }
        $blockers = $this->blockers($account);
        if ($blockers !== []) {
            $msg = $label.': automation is BLOCKED, nothing was read or changed ('.implode('; ', $blockers).').';
            if ($execute) {
                $state->update(['reconcile_started_at' => now(), 'reconcile_finished_at' => now(), 'reconcile_ok' => false, 'reconcile_mode' => $this->service->liveWrites() ? 'live' : 'dry_run',
                    'reconcile_error' => mb_substr($msg, 0, 600), 'consecutive_failures' => $state->consecutive_failures + 1]);
            }
            $this->record($account, false, $this->service->liveWrites(), $msg, ['failures' => [['code' => null, 'kind' => 'blocked', 'message' => $msg]], 'blockers' => $blockers], $actor, $execute);

            return ['ok' => false, 'account' => $account, 'status' => 'blocked', 'message' => $msg, 'blockers' => $blockers];
        }

        $lock = Cache::lock('shopify-coupon-automation:'.$account, (int) config('shopify_coupons.automation.lock_seconds', 900));
        if (! $lock->get()) {
            return ['ok' => true, 'account' => $account, 'status' => 'skipped_locked', 'message' => $label.': a run is already in progress, this one was skipped.'];
        }

        $live = $this->service->liveWrites();
        $mode = $live ? 'live' : 'dry_run';
        try {
            if ($execute) {
                $state->update(['reconcile_started_at' => now()]);
            }
            $refresh = $execute ? $this->refresher->refresh($account) : ['ok' => null, 'status' => 'not_run', 'message' => 'preview: the sales refresh is not run'];
            $this->sales->forget($account);

            // The INITIAL load must have completed once. Until a complete refresh has ever been recorded the ledger is unproven, so no
            // coupon of this account is read or changed (not even a removal): the run just reports why and tries the refresh again.
            $awaitingFirst = $execute && ! ShopifyCouponAccountState::query()->where('account', $account)->whereNotNull('sales_refreshed_at')->exists();
            $coupons = $awaitingFirst ? collect() : ShopifyCoupon::query()->where('account', $account)->whereNotNull('discount_id')->whereIn('sync_status', ['verified', 'drift'])->orderBy('id')->get();
            $unconfirmed = ShopifyCoupon::query()->where('account', $account)->where(fn ($q) => $q->whereNull('discount_id')->orWhereNotIn('sync_status', ['verified', 'drift']))->count();
            $results = [];
            foreach ($coupons as $c) {
                $results[] = $this->syncCoupon($account, $c, $actor);
            }
            $summary = $this->summarise($account, $refresh, $results, $unconfirmed);
            if ($awaitingFirst) {
                $summary['failures'][] = ['code' => null, 'kind' => 'awaiting_first_refresh', 'attempts' => 1,
                    'message' => 'The initial sales refresh has not completed yet ('.($refresh['message'] ?? 'no result').'); no coupon was read or changed.'];
            }
            $refreshFailed = ($refresh['status'] ?? '') === 'failed';
            $ok = $summary['failures'] === [] && ! $refreshFailed;
            $message = $label.' ['.$mode.']: '.$summary['coupons'].' coupon(s) checked, removed '.$summary['removed_count'].', enrolled '.$summary['added_count']
                .', reactivated '.$summary['reactivated_count'].', deactivated '.$summary['deactivated_count'].', held '.$summary['held_count']
                .'; sales refresh: '.($refresh['status'] ?? '?').($ok ? '' : '; FAILURES: '.count($summary['failures']).($refreshFailed ? ' + sales refresh' : '')).'.';

            if ($execute) {
                $state->update([
                    'reconcile_finished_at' => now(), 'reconcile_ok' => $ok, 'reconcile_mode' => $mode, 'reconcile_summary' => $summary,
                    'reconcile_error' => $ok ? null : mb_substr(($summary['failures'][0]['message'] ?? ($refresh['message'] ?? 'failed')), 0, 600),
                    'reconcile_ok_at' => ($ok && $summary['data_fresh']) ? now() : $state->reconcile_ok_at,   // "successful" means no failure AND the data was proven fresh
                    'consecutive_failures' => $ok ? 0 : $state->consecutive_failures + 1,
                ]);
            }
            $this->record($account, $ok, $live, $message, $summary, $actor, $execute);

            return ['ok' => $ok, 'account' => $account, 'status' => $awaitingFirst ? 'awaiting_first_refresh' : ($ok ? 'completed' : 'completed_with_failures'), 'mode' => $mode, 'message' => $message, 'refresh' => $refresh, 'summary' => $summary, 'results' => $results];
        } catch (\Throwable $e) {
            $msg = $label.': the run stopped unexpectedly ('.get_class($e).': '.mb_substr($e->getMessage(), 0, 200).').';
            if ($execute) {
                $state->update(['reconcile_finished_at' => now(), 'reconcile_ok' => false, 'reconcile_mode' => $mode, 'reconcile_error' => $msg, 'consecutive_failures' => $state->consecutive_failures + 1]);
            }
            $this->record($account, false, $live, $msg, ['failures' => [['code' => null, 'kind' => 'exception', 'message' => $msg]]], $actor, $execute);

            return ['ok' => false, 'account' => $account, 'status' => 'failed', 'mode' => $mode, 'message' => $msg];
        } finally {
            $lock->release();
        }
    }

    /**
     * All accounts, each fully independent: an exception or failure in one never stops the others.
     *
     * @param  list<string>|null  $accounts
     * @param  array{execute?: bool, actor?: string}  $opts
     * @return array<string, array<string, mixed>>
     */
    public function runAll(?array $accounts = null, array $opts = []): array
    {
        $out = [];
        foreach ($accounts ?? ShopifyCouponAccounts::deployed() as $account) {
            try {
                $out[$account] = $this->run($account, $opts);
            } catch (\Throwable $e) {
                $out[$account] = ['ok' => false, 'account' => $account, 'status' => 'failed', 'message' => ShopifyCouponAccounts::label($account).': '.get_class($e).': '.mb_substr($e->getMessage(), 0, 200)];
                Log::error('ShopifyCoupons automation: account run threw', ['account' => $account, 'error' => $e->getMessage()]);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function syncCoupon(string $account, ShopifyCoupon $coupon, string $actor): array
    {
        $retries = max(0, (int) config('shopify_coupons.automation.retries', 2));
        $attempt = 0;
        while (true) {
            // reenroll is ALWAYS on here: a SKU that is L30 = 0 again goes back without anybody passing a flag
            $r = $this->service->syncEligibility($account, (int) $coupon->id, ['reenroll' => true], $actor);
            $temporary = ! $r['ok'] && in_array($r['kind'] ?? null, self::RETRYABLE, true);
            if (! $temporary || $attempt >= $retries) {
                break;
            }
            $attempt++;
            $us = max(0, (int) config('shopify_coupons.automation.retry_sleep_ms', 3000)) * 1000 * $attempt;
            self::$sleeper ? (self::$sleeper)($us) : usleep($us);
        }
        $r['attempts'] = $attempt + 1;
        $r['code'] = $r['coupon']['code'] ?? $coupon->code;

        return $r;
    }

    /**
     * @param  array<string, mixed>  $refresh
     * @param  list<array<string, mixed>>  $results
     * @return array<string, mixed>
     */
    private function summarise(string $account, array $refresh, array $results, int $unconfirmed): array
    {
        $s = ['coupons' => count($results), 'skipped_unconfirmed' => $unconfirmed, 'removed' => [], 'added' => [], 'held' => [], 'held_back' => [], 'missing_zero' => [], 'reactivated' => [], 'deactivated' => [], 'failures' => []];
        foreach ($results as $r) {
            $code = (string) ($r['code'] ?? '?');
            if (! $r['ok']) {
                // a failed coupon is reported ONLY as a failure: nothing it attempted counts as removed / added / reactivated / deactivated
                $s['failures'][] = ['code' => $code, 'kind' => $r['kind'] ?? null, 'message' => mb_substr((string) $r['message'], 0, 400), 'attempts' => $r['attempts'] ?? 1];

                continue;
            }
            foreach ((array) ($r['removed'] ?? []) as $sku) {
                $s['removed'][] = ['coupon' => $code, 'sku' => $sku];
            }
            foreach ((array) ($r['added'] ?? []) as $sku) {
                $s['added'][] = ['coupon' => $code, 'sku' => $sku];
            }
            foreach ((array) ($r['held'] ?? []) as $h) {
                $s['held'][] = ['coupon' => $code, 'sku' => $h['sku'], 'state' => $h['state'], 'reason' => $h['reason']];
            }
            foreach ((array) ($r['skipped'] ?? []) as $h) {
                $s['held_back'][] = ['coupon' => $code, 'sku' => $h['sku'], 'state' => $h['state'], 'reason' => $h['reason']];
            }
            foreach ((array) ($r['missing_zero'] ?? []) as $sku) {
                $s['missing_zero'][] = ['coupon' => $code, 'sku' => $sku];
            }
            if (! empty($r['reactivated'])) {
                $s['reactivated'][] = $code;
            }
            if (($r['coupon_state'] ?? null) === 'deactivated_no_eligible_products') {
                $s['deactivated'][] = ['coupon' => $code, 'original_ends_at' => $r['original_ends_at'] ?? null];
            }
        }
        $s['removed_count'] = count($s['removed']);
        $s['added_count'] = count($s['added']);
        $s['held_count'] = count($s['held']) + count($s['held_back']);
        $s['reactivated_count'] = count($s['reactivated']);
        $s['deactivated_count'] = count($s['deactivated']);
        $s['refresh_status'] = $refresh['status'] ?? null;
        $s['refresh_message'] = $refresh['message'] ?? null;
        $health = $this->service->salesHealth($account);
        $s['data_fresh'] = $health['healthy'];
        $s['data_problems'] = $health['problems'];
        // keep the stored summary small
        foreach (['removed', 'added', 'held', 'held_back', 'missing_zero'] as $k) {
            $s[$k] = array_slice($s[$k], 0, 50);
        }

        return $s;
    }

    /** One audit row + one log line per account run. @param  array<string, mixed>  $summary */
    private function record(string $account, bool $ok, bool $live, string $message, array $summary, string $actor, bool $execute): void
    {
        try {
            ShopifyCouponAuditLog::query()->create([
                'account' => $account, 'action' => $execute ? 'automation_run' : 'automation_preview', 'ok' => $ok, 'dry_run' => ! $live,
                'kind' => $ok ? null : 'automation_failed', 'message' => mb_substr($message, 0, 2000), 'details' => $summary, 'actor' => $actor,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ShopifyCoupons automation: audit write failed', ['account' => $account, 'error' => mb_substr($e->getMessage(), 0, 150)]);
        }
        Log::log($ok ? 'info' : 'warning', 'ShopifyCoupons automation '.($execute ? 'run' : 'preview'), [
            'account' => $account, 'ok' => $ok, 'mode' => $live ? 'live' : 'dry_run', 'removed' => $summary['removed_count'] ?? null, 'added' => $summary['added_count'] ?? null,
            'failures' => count($summary['failures'] ?? []),
        ]);
    }

    // ------------------------------------------------------------------------------------------------------------
    // switch + status (everything below is local: no Shopify call)
    // ------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function setEnabled(string $account, bool $on, ?string $actor = null): array
    {
        ShopifyCouponAccounts::assertValid($account);
        if ($on && ($blockers = $this->blockers($account)) !== []) {
            return ['ok' => false, 'kind' => 'automation_blocked', 'account' => $account, 'automation_enabled' => false, 'blockers' => $blockers,
                'message' => ShopifyCouponAccounts::label($account).' automation cannot be switched ON: '.implode('; ', $blockers).'.'];
        }
        $state = ShopifyCouponAccountState::forAccount($account);
        $state->update(['automation_enabled' => $on, 'automation_changed_by' => $actor, 'automation_changed_at' => now()]);
        ShopifyCouponAuditLog::query()->create([
            'account' => $account, 'action' => 'automation_switch', 'ok' => true, 'dry_run' => false,
            'message' => 'Automation '.($on ? 'ON' : 'OFF').' for '.ShopifyCouponAccounts::label($account).'.'.($on && ! $this->service->liveWrites() ? ' (live writes are disabled: runs are dry runs)' : ''), 'actor' => $actor,
        ]);

        return ['ok' => true, 'account' => $account, 'automation_enabled' => $on, 'mode' => $this->service->liveWrites() ? 'live' : 'dry_run'];
    }

    /** Next time this account's job is due, from the registered schedule (null if it is not scheduled). */
    public static function nextRun(string $account): ?Carbon
    {
        try {
            foreach (app(Schedule::class)->events() as $event) {
                if ($event->description === self::eventName($account)) {
                    return Carbon::instance($event->nextRunDate());
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /**
     * What the Shopify coupon page shows for ONE account. Local data only (no Shopify request), cheap enough for every page load.
     *
     * @return array<string, mixed>
     */
    public function status(string $account): array
    {
        ShopifyCouponAccounts::assertValid($account);
        $live = $this->service->liveWrites();
        $installed = ShopifyCouponAccountState::tableExists();
        $state = $installed ? (ShopifyCouponAccountState::query()->where('account', $account)->first() ?? new ShopifyCouponAccountState(['account' => $account, 'automation_enabled' => false])) : new ShopifyCouponAccountState(['account' => $account, 'automation_enabled' => false]);

        $this->sales->forget($account);
        $health = $this->sales->snapshot($account);

        $coupons = ShopifyCoupon::query()->where('account', $account)->with('items')->orderBy('id')->get();
        $enrolled = [];      // sku => coupon code (on a confirmed coupon, not removed)
        $removed = [];       // sku => coupon code (taken off because it sold)
        foreach ($coupons as $c) {
            foreach ($c->items as $it) {
                if ($it->state === ShopifyCouponService::ITEM_REMOVED_SOLD) {
                    $removed[$it->sku] = $c->code;
                } elseif ($c->discount_id) {
                    $enrolled[$it->sku] = $c->code;
                }
            }
        }
        $cls = $this->sales->classify($account, array_values(array_unique(array_merge(array_keys($enrolled), array_keys($removed)))));
        $by = fn (array $skus, string $state) => array_values(array_filter($skus, fn ($s) => ($cls[$s]['state'] ?? null) === $state));
        $enrolledSkus = array_keys($enrolled);
        $removedSkus = array_keys($removed);
        $sinceDay = now()->subDay();
        $failed = ShopifyCouponAuditLog::query()->where('account', $account)->where('ok', 0)->where('created_at', '>=', $sinceDay)->whereNotIn('action', ['automation_preview'])->orderByDesc('id')->limit(5)->get(['action', 'kind', 'message', 'created_at']);

        $blockers = $this->blockers($account);
        $lastAttempt = $state->reconcile_finished_at ?? $state->automation_changed_at;
        $overdueMin = (int) config('shopify_coupons.automation.overdue_minutes', 35);

        return [
            'account' => $account, 'label' => ShopifyCouponAccounts::label($account),
            'installed' => $installed,
            'blockers' => $blockers,
            'blocked' => $blockers !== [],
            'sales_source' => ShopifyCouponSales::salesSource($account),
            'last_refresh_source' => $state->sales_source,
            // switched ON but no run finished for a while: the scheduler is not firing this job (the job is then simply not acting; nothing unsafe happens)
            'overdue' => (bool) $state->automation_enabled && $lastAttempt !== null && $lastAttempt->lt(now()->subMinutes($overdueMin)),
            'overdue_minutes' => $overdueMin,
            'automation_enabled' => (bool) $state->automation_enabled,
            'automation_changed_by' => $state->automation_changed_by,
            'automation_changed_at' => $state->automation_changed_at?->toIso8601String(),
            'live_writes' => $live,
            'mode' => $live ? 'live' : 'dry_run',
            'effective' => ! $state->automation_enabled ? 'off' : ($blockers !== [] ? 'blocked' : ($live ? 'live' : 'dry_run')),
            'ledger' => ['source' => $health['source'], 'fresh' => $health['healthy'], 'problems' => $health['problems'], 'rows' => $health['rows'], 'latest_order_at' => $health['latest_order_at']],
            'sales_refreshed_at' => $state->sales_refreshed_at?->toIso8601String(),
            'sales_refresh_ok' => $state->sales_refresh_ok,
            'sales_refresh_error' => $state->sales_refresh_error,
            'sales_refresh_attempted_at' => $state->sales_refresh_attempted_at?->toIso8601String(),
            'max_refresh_age_minutes' => (int) config('shopify_coupons.l30.max_refresh_age_minutes', 30),
            'reconcile_ok_at' => $state->reconcile_ok_at?->toIso8601String(),
            'reconcile_finished_at' => $state->reconcile_finished_at?->toIso8601String(),
            'reconcile_ok' => $state->reconcile_ok,
            'reconcile_mode' => $state->reconcile_mode,
            'reconcile_error' => $state->reconcile_error,
            'consecutive_failures' => (int) $state->consecutive_failures,
            'schedule' => self::SCHEDULE[$account] ?? null,
            'next_run_at' => self::nextRun($account)?->toIso8601String(),
            'counts' => [
                'eligible_zero' => count($by(array_merge($enrolledSkus, $removedSkus), ShopifyCouponSales::ZERO)),
                'sold_pending_removal' => count($by($enrolledSkus, ShopifyCouponSales::SOLD)),
                'zero_pending_enrollment' => count($by($removedSkus, ShopifyCouponSales::ZERO)),
                'held' => count($by(array_merge($enrolledSkus, $removedSkus), ShopifyCouponSales::UNKNOWN)) + count($by(array_merge($enrolledSkus, $removedSkus), ShopifyCouponSales::UNAVAILABLE)),
                'failed_operations_24h' => ShopifyCouponAuditLog::query()->where('account', $account)->where('ok', 0)->where('created_at', '>=', $sinceDay)->whereNotIn('action', ['automation_preview'])->count(),
            ],
            'sold_pending_removal' => $by($enrolledSkus, ShopifyCouponSales::SOLD),
            'zero_pending_enrollment' => $by($removedSkus, ShopifyCouponSales::ZERO),
            'held_skus' => array_values(array_map(fn ($s) => ['sku' => $s, 'state' => $cls[$s]['state'], 'reason' => $cls[$s]['reason']], array_filter(array_merge($enrolledSkus, $removedSkus), fn ($s) => in_array($cls[$s]['state'] ?? null, [ShopifyCouponSales::UNKNOWN, ShopifyCouponSales::UNAVAILABLE], true)))),
            'recent_failures' => $failed->map(fn ($f) => ['action' => $f->action, 'kind' => $f->kind, 'message' => mb_substr((string) $f->message, 0, 200), 'at' => $f->created_at?->toIso8601String()])->all(),
            'coupons' => $coupons->map(fn ($c) => [
                'id' => $c->id, 'code' => $c->code, 'shopify_status' => $c->shopify_status, 'sync_status' => $c->sync_status, 'last_verified_at' => $c->last_verified_at?->toIso8601String(),
                'last_error' => $c->last_error ? mb_substr($c->last_error, 0, 160) : null, 'auto_deactivated' => $c->auto_deactivated_at !== null,
                'skus' => $c->items->where('state', '!=', ShopifyCouponService::ITEM_REMOVED_SOLD)->count(),
            ])->all(),
        ];
    }
}
