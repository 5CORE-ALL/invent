<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifyCouponAccountState;
use App\Services\Business5CoreB2bApiService;
use App\Services\MarketplaceManager\B5cB2bOrderSyncService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The independent, frequent sales refresh behind the 10-minute coupon automation.
 *
 * WHY. The ledgers the strict L30 rule reads are filled by syncs that run twice a day. That cannot support a 10-minute coupon
 * job, and nothing records whether a sync finished. This class re-ingests RECENT orders per account through the very same ingest
 * code (nothing is recalculated, no other filter is invented) and records, only after a COMPLETE success, when it happened.
 * ShopifyCouponSales trusts "zero" only while that timestamp is recent.
 *
 *   shopify_b2c  app:fetch-shopify-b2c-metrics --days=N   (the B2C store; the ledger keeps only "Shopify B2C"-tagged, non-cancelled orders)
 *   pls          app:fetch-pls-sales-data --days=N        (the PLS store; every order)
 *   b5c          business5core.com B2B orders -> B5cB2bOrderSyncService::syncLedgerOnly (NO Shopify import side effects),
 *                or, when that API is not configured, app:fetch-shopify-b2b-metrics --days=N (the B5C store, "wsaio-app" tagged)
 *
 * WINDOW. N = max(lookback_days, whole days since the previous COMPLETE refresh + 1) so consecutive windows always overlap and
 * never leave a gap; the first run (or a gap longer than bootstrap_days) reads bootstrap_days (>= the 30-day L30 window).
 * Never --fresh (that truncates the ledger). Orders changed after creation (refund / cancel of an old order) are only picked up by
 * the twice-daily 60-day sync; until then such a SKU stays "sold", which is the safe direction.
 *
 * DETECTION. A refresh counts only when the command exits 0 (the two commands that used to exit 0 after a stopped run were fixed).
 * Failure / exception / "a full sync is running right now" never advances the timestamp. It is local DB writes + read-only
 * Shopify order reads: no coupon, price, inventory, MAP or listing call.
 */
class ShopifyCouponSalesRefresher
{
    /** Name of the scheduled twice-daily full sync per account (Console\Kernel). While it runs, this refresh stands aside. */
    private const FULL_SYNC_EVENTS = [
        ShopifyCouponAccounts::B2C => 'shopify-b2c-metrics',
        ShopifyCouponAccounts::B5C => 'shopify-b2b-metrics',
        ShopifyCouponAccounts::PLS => 'fetch-pls-sales-data',
    ];

    /** @var (\Closure(array<string, mixed>): array{ok: bool, message: ?string})|null test seam: runs one refresh job */
    private static ?\Closure $runner = null;

    /** @param  (\Closure(array<string, mixed>): array{ok: bool, message: ?string})|null  $runner */
    public static function useRunner(?\Closure $runner): void
    {
        self::$runner = $runner;
    }

    /**
     * What a refresh would run, without running it.
     *
     * @return array{account: string, days: int, bootstrap: bool, job: array<string, mixed>, since: ?string, source: string}
     */
    public function plan(string $account): array
    {
        ShopifyCouponAccounts::assertValid($account);
        $bootstrapDays = max(31, (int) config('shopify_coupons.l30.refresh.bootstrap_days', 35));
        $lookback = max(1, (int) config('shopify_coupons.l30.refresh.lookback_days', 2));
        $last = ShopifyCouponAccountState::tableExists() ? ShopifyCouponAccountState::query()->where('account', $account)->value('sales_refreshed_at') : null;
        $last = $last ? Carbon::parse($last) : null;

        $bootstrap = $last === null || $last->lt(Carbon::now()->subDays($bootstrapDays - 1));
        $days = $bootstrap ? $bootstrapDays : min($bootstrapDays, max($lookback, (int) ceil($last->diffInSeconds(Carbon::now(), true) / 86400) + 1));

        return ['account' => $account, 'days' => $days, 'bootstrap' => $bootstrap, 'job' => $this->job($account, $days), 'since' => $last?->toIso8601String(), 'source' => ShopifyCouponSales::salesSource($account)];
    }

    /** @return array<string, mixed> */
    private function job(string $account, int $days): array
    {
        return match ($account) {
            ShopifyCouponAccounts::B2C => ['kind' => 'artisan', 'command' => 'app:fetch-shopify-b2c-metrics', 'params' => ['--days' => $days]],
            ShopifyCouponAccounts::PLS => ['kind' => 'artisan', 'command' => 'app:fetch-pls-sales-data', 'params' => ['--days' => $days]],
            default => app(Business5CoreB2bApiService::class)->isConfigured()
                ? ['kind' => 'b5c_api', 'from' => Carbon::now()->subDays($days)->toDateString(), 'days' => $days]
                : ['kind' => 'artisan', 'command' => 'app:fetch-shopify-b2b-metrics', 'params' => ['--days' => $days]],
        };
    }

    /**
     * Refresh one account's ledger. Safe to call concurrently (per-account lock) and repeatedly (idempotent upserts).
     *
     * @return array{ok: bool, account: string, status: string, message: string, days?: int, bootstrap?: bool}
     *         status: refreshed | failed | deferred (a full sync is running) | busy (another refresh is running) | dry_run
     */
    public function refresh(string $account, bool $dryRun = false): array
    {
        $plan = $this->plan($account);
        if ($dryRun) {
            return ['ok' => true, 'account' => $account, 'status' => 'dry_run', 'days' => $plan['days'], 'bootstrap' => $plan['bootstrap'], 'job' => $plan['job'],
                'message' => 'DRY RUN: would refresh '.ShopifyCouponAccounts::label($account).' sales for the last '.$plan['days'].' day(s) ('.($plan['job']['command'] ?? 'B5C B2B ledger-only sync').').'];
        }
        if (! ShopifyCouponAccountState::tableExists()) {
            return ['ok' => false, 'account' => $account, 'status' => 'failed', 'message' => 'The coupon automation tables are not installed (run the migration).'];
        }

        $lock = Cache::lock('shopify-coupon-sales-refresh:'.$account, (int) config('shopify_coupons.automation.lock_seconds', 900));
        if (! $lock->get()) {
            return ['ok' => false, 'account' => $account, 'status' => 'busy', 'message' => 'A sales refresh for this account is already running.'];
        }
        try {
            if ($this->fullSyncRunning($account)) {
                return ['ok' => false, 'account' => $account, 'status' => 'deferred', 'message' => 'The scheduled full '.ShopifyCouponAccounts::label($account).' sales sync is running right now; this refresh stands aside and the sales data is NOT treated as fresh until it completes.'];
            }

            $state = ShopifyCouponAccountState::forAccount($account);
            $startedAt = Carbon::now();
            $state->update(['sales_refresh_attempted_at' => $startedAt, 'sales_refresh_days' => $plan['days']]);

            try {
                $res = (self::$runner ?? fn (array $job) => $this->run($job))($plan['job']);
            } catch (\Throwable $e) {
                $res = ['ok' => false, 'message' => 'refresh threw '.get_class($e).': '.$e->getMessage()];
            }

            if (! empty($res['ok'])) {
                $state->update(['sales_refreshed_at' => $startedAt, 'sales_refresh_ok' => true, 'sales_refresh_error' => null, 'sales_source' => $plan['source']]);
                Log::info('ShopifyCoupons sales refresh ok', ['account' => $account, 'days' => $plan['days'], 'bootstrap' => $plan['bootstrap']]);

                return ['ok' => true, 'account' => $account, 'status' => 'refreshed', 'days' => $plan['days'], 'bootstrap' => $plan['bootstrap'], 'message' => 'Sales ledger refreshed ('.$plan['days'].' day window).'];
            }

            $msg = self::clean((string) ($res['message'] ?? 'refresh failed'));
            $state->update(['sales_refresh_ok' => false, 'sales_refresh_error' => $msg]);   // sales_refreshed_at is NOT advanced
            Log::warning('ShopifyCoupons sales refresh FAILED', ['account' => $account, 'error' => $msg]);

            return ['ok' => false, 'account' => $account, 'status' => 'failed', 'days' => $plan['days'], 'bootstrap' => $plan['bootstrap'], 'message' => 'Sales refresh failed: '.$msg.'. The sales data is NOT treated as fresh.'];
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, mixed>  $job @return array{ok: bool, message: ?string} */
    private function run(array $job): array
    {
        if ($job['kind'] === 'b5c_api') {
            $r = app(B5cB2bOrderSyncService::class)->syncLedgerOnly((string) $job['from']);

            return ['ok' => (bool) ($r['success'] ?? false), 'message' => (string) ($r['message'] ?? '')];
        }

        $out = new BufferedOutput();
        $code = Artisan::call((string) $job['command'], (array) $job['params'], $out);

        return ['ok' => $code === 0, 'message' => $code === 0 ? null : 'exit code '.$code.self::lastErrorLine($out->fetch())];
    }

    private static function lastErrorLine(string $output): string
    {
        $found = '';
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (preg_match('/(fail|error|stopped|missing|denied|invalid)/i', $line)) {
                $found = trim($line);
            }
        }

        return $found === '' ? '' : ' ('.$found.')';
    }

    /** Strip anything token-shaped and cap the length: this text is stored and shown. */
    private static function clean(string $m): string
    {
        $m = (string) preg_replace('/shp[a-z]{2}_[A-Za-z0-9]+/', 'shp**_***', $m);
        $m = (string) preg_replace('/[A-Za-z0-9_\-]{32,}/', '***', $m);

        return mb_substr(trim($m), 0, 300);
    }

    /** Is the scheduled twice-daily full sync for this account running (its overlap mutex is held)? Unknown counts as "not running". */
    private function fullSyncRunning(string $account): bool
    {
        $name = self::FULL_SYNC_EVENTS[$account] ?? null;
        if ($name === null) {
            return false;
        }
        try {
            foreach (app(Schedule::class)->events() as $event) {
                if ($event->description === $name && $event->mutex->exists($event)) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // no schedule available in this context
        }

        return false;
    }
}
