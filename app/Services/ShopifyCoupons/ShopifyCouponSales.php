<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifyCouponAccountState;
use App\Models\ShopifySku;
use App\Support\Marketplace\SoldWindows;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE L30 gate for Shopify coupons. A SKU may be on a coupon this app manages only while its OWN account's L30 sold
 * quantity is exactly 0. This class is read-only and never writes anywhere.
 *
 * Canonical L30 per account (the same ledgers and filters the pricing pages / Channel Master read; nothing new is
 * invented, the rule is only made stricter where a looser reading could let a sold SKU through):
 *
 *   shopify_b2c  shopify_b2c_daily_data  period = 'l30'  financial_status != refunded   (Shopifyb2cController::shopifyB2cL30QtyBySku)
 *   b5c          shopify_b2b_daily_data  period = 'l30'  financial_status NOT IN refunded/cancelled/canceled
 *                                                                                      (ShopifyB2BDailyData::countableSales, Shopifyb2bController)
 *   pls          pls_sales               order_date in the rolling Pacific window        (ChannelMasterController PLS L30 / PlsController L7)
 *
 * Deliberately NOT used: shopify_skus.quantity ("OV L30", all channels together: another account's sales), and
 * pls_products.p_l30 / business_5core_products.b5c_l30 (those hold the PREVIOUS CALENDAR MONTH, not a rolling 30 days).
 *
 * FRESHNESS. The twice-daily syncs that fill these ledgers prove nothing about how current they are (a partial or failed sync
 * still touches updated_at, a quiet store has no new orders). So "zero" is believed only while this app's OWN refresh
 * (ShopifyCouponSalesRefresher, which re-ingests recent orders through the same ingest code) finished COMPLETELY within
 * shopify_coupons.l30.max_refresh_age_minutes. That timestamp lives in shopify_coupon_account_states.sales_refreshed_at
 * and is written only after a refresh succeeds. Sold SKUs are still reported sold whatever the freshness.
 *
 * Stricter than the pages in three documented ways: rows with a NULL financial_status are counted (the pages' `!=`
 * silently drops them), the PLS window is the union of the two existing PLS windows (today-30 .. now), and
 * SKUs are matched on their compact form (ND 58 = ND-58 = nd58, NBSP-safe) so a spelling difference cannot hide a sale.
 *
 * States per SKU:
 *   sold         L30 >= 1                                        -> never enrol, remove from managed coupons
 *   zero         L30 = 0 AND the ledger is demonstrably fresh    -> the ONLY eligible state
 *   unknown      NULL / ambiguous quantity (or empty SKU)        -> never enrol, never removed because of it
 *   unavailable  the ledger is missing, empty or stale           -> never enrol, never removed because of it
 * "No row" counts as zero only because an order ledger has no row for a SKU that did not sell; that belief is
 * withheld (unavailable) the moment the ledger itself looks stale. Missing / null data is NEVER read as zero.
 */
class ShopifyCouponSales
{
    public const ZERO = 'zero';
    public const SOLD = 'sold';
    public const UNKNOWN = 'unknown';
    public const UNAVAILABLE = 'unavailable';

    /** @var array<string, array{at: Carbon, snap: array<string, mixed>}> */
    private array $cache = [];

    public function forget(?string $account = null): void
    {
        if ($account === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$account]);
        }
    }

    /** Which ledger an account reads. Fixed per account: this is the account-isolation guarantee for sales data. */
    public static function ledger(string $account): array
    {
        ShopifyCouponAccounts::assertValid($account);

        return match ($account) {
            ShopifyCouponAccounts::B2C => ['table' => 'shopify_b2c_daily_data', 'kind' => 'daily', 'excluded' => ['refunded'], 'label' => 'shopify_b2c_daily_data (period=l30)'],
            ShopifyCouponAccounts::B5C => ['table' => 'shopify_b2b_daily_data', 'kind' => 'daily', 'excluded' => ['refunded', 'cancelled', 'canceled'], 'label' => 'shopify_b2b_daily_data (period=l30)'],
            ShopifyCouponAccounts::PLS => ['table' => 'pls_sales', 'kind' => 'pls', 'excluded' => [], 'label' => 'pls_sales (rolling Pacific window)'],
        };
    }

    /**
     * @return array{account: string, source: string, healthy: bool, problems: list<string>, rows: int, qty: array<string, int>, null_keys: array<string, bool>, checked_at: string}
     */
    public function snapshot(string $account): array
    {
        $ttl = (int) config('shopify_coupons.l30.snapshot_ttl_seconds', 60);
        $hit = $this->cache[$account] ?? null;
        if ($hit && $hit['at']->diffInSeconds(Carbon::now(), true) < $ttl) {
            return $hit['snap'];
        }
        $snap = $this->build($account);
        $this->cache[$account] = ['at' => Carbon::now(), 'snap' => $snap];

        return $snap;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{state: string, l30: ?int, reason: ?string}> keyed by the SKU as given
     */
    public function classify(string $account, array $skus): array
    {
        $snap = $this->snapshot($account);
        $out = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $key = ShopifySku::compactSkuForLookup($sku);
            if ($key === '') {
                $out[$sku] = ['state' => self::UNKNOWN, 'l30' => null, 'reason' => 'SKU is empty, so its sales cannot be looked up'];
            } elseif (isset($snap['qty'][$key]) && $snap['qty'][$key] >= 1) {
                $out[$sku] = ['state' => self::SOLD, 'l30' => $snap['qty'][$key], 'reason' => 'L30 = '.$snap['qty'][$key].' (sold in the last 30 days)'];
            } elseif (isset($snap['null_keys'][$key])) {
                $out[$sku] = ['state' => self::UNKNOWN, 'l30' => null, 'reason' => 'L30 quantity is NULL in the sales ledger; not treated as zero'];
            } elseif (isset($snap['qty'][$key])) {
                $out[$sku] = ['state' => self::UNKNOWN, 'l30' => null, 'reason' => 'ledger rows exist for this SKU but their quantities add up to '.$snap['qty'][$key].' (ambiguous); not treated as zero'];
            } elseif (! $snap['healthy']) {
                $out[$sku] = ['state' => self::UNAVAILABLE, 'l30' => null, 'reason' => 'sales data is not trustworthy: '.implode('; ', $snap['problems'])];
            } else {
                $out[$sku] = ['state' => self::ZERO, 'l30' => 0, 'reason' => null];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function build(string $account): array
    {
        $ledger = self::ledger($account);
        $snap = ['account' => $account, 'source' => $ledger['label'], 'healthy' => false, 'problems' => [], 'rows' => 0, 'qty' => [], 'null_keys' => [], 'checked_at' => Carbon::now()->toIso8601String(), 'refreshed_at' => null, 'latest_order_at' => null];

        try {
            if (! Schema::hasTable($ledger['table'])) {
                $snap['problems'][] = 'sales table '.$ledger['table'].' does not exist';

                return $snap;
            }
            $this->refreshProof($account, $snap);
            $rows = $ledger['kind'] === 'pls' ? $this->plsRows($ledger, $snap) : $this->orderLedgerRows($ledger, $snap);
        } catch (\Throwable $e) {
            $snap['problems'][] = 'sales data could not be read ('.mb_substr($e->getMessage(), 0, 120).')';
            $snap['healthy'] = false;

            return $snap;
        }

        foreach ($rows as $r) {
            $key = ShopifySku::compactSkuForLookup((string) $r->sku);
            if ($key === '') {
                continue;
            }
            $snap['rows']++;
            if ($r->quantity === null || ! is_numeric($r->quantity)) {
                $snap['null_keys'][$key] = true;

                continue;
            }
            $snap['qty'][$key] = ($snap['qty'][$key] ?? 0) + (int) $r->quantity;
        }
        $snap['healthy'] = $snap['problems'] === [];

        return $snap;
    }

    /**
     * The freshness proof: this app's own complete sales refresh for THIS account (never another account's).
     *
     * @param  array<string, mixed>  $snap
     */
    public const SOURCE_B5C_API = 'business5core_api';
    public const SOURCE_B5C_SHOPIFY = 'shopify_b5c';

    /**
     * Which ingest path fills this account's ledger RIGHT NOW. B2C and PLS have exactly one. B5C has two, chosen by the same
     * predicate the existing ingest uses (FetchShopifyB2BMetrics): the business5core.com B2B API when its key is configured,
     * otherwise the Shopify B5C store.
     */
    public static function salesSource(string $account): string
    {
        return match ($account) {
            ShopifyCouponAccounts::B2C => 'shopify_b2c',
            ShopifyCouponAccounts::PLS => 'pls',
            default => app(\App\Services\Business5CoreB2bApiService::class)->isConfigured() ? self::SOURCE_B5C_API : self::SOURCE_B5C_SHOPIFY,
        };
    }

    /** Why this account's sales SOURCE cannot be trusted (empty = fine). @return list<string> */
    public static function sourceProblems(string $account): array
    {
        if ($account !== ShopifyCouponAccounts::B5C) {
            return [];
        }
        $now = self::salesSource($account);
        $confirmed = trim((string) config('shopify_coupons.b5c.confirmed_sales_source', ''));
        if ($confirmed === '') {
            return ['the authoritative B5C sales source is not confirmed (the app reads '.$now.'; set SHOPIFY_COUPON_B5C_SALES_SOURCE to confirm it)'];
        }
        if ($confirmed !== $now) {
            return ['the confirmed B5C sales source is '.$confirmed.' but the app now reads '.$now.' (configuration changed: re-confirm it)'];
        }

        return [];
    }

    private function refreshProof(string $account, array &$snap): void
    {
        $maxAge = (int) config('shopify_coupons.l30.max_refresh_age_minutes', 30);
        if (! ShopifyCouponAccountState::tableExists()) {
            $snap['problems'][] = 'the coupon automation tables are not installed, so no sales refresh can be proven';

            return;
        }
        $state = ShopifyCouponAccountState::query()->where('account', $account)->first();
        $at = $state?->sales_refreshed_at;
        $snap['refreshed_at'] = $at?->toIso8601String();
        $why = $state && $state->sales_refresh_ok === false && $state->sales_refresh_error ? ' (the latest refresh attempt failed: '.mb_substr((string) $state->sales_refresh_error, 0, 160).')' : '';
        foreach (self::sourceProblems($account) as $p) {
            $snap['problems'][] = $p;
        }
        if ($at !== null && ($state->sales_source ?? null) !== self::salesSource($account)) {
            $snap['problems'][] = 'the last complete refresh read "'.($state->sales_source ?: 'an unknown source').'" but this account now reads "'.self::salesSource($account).'"; refresh again before trusting zero';
        }
        if ($at === null) {
            $snap['problems'][] = 'no complete sales refresh has been recorded for this account yet'.$why;
        } elseif ($at->lt(Carbon::now()->subMinutes($maxAge))) {
            $snap['problems'][] = 'the last complete sales refresh was at '.$at->toDateTimeString().' (older than '.$maxAge.' min)'.$why;
        }
    }

    /**
     * B2C / B5C. Health = the table has rows AND the sync's period labels agree with order_date (the refresh relabels
     * every run, so a disagreement means the labels are not current). The newest order date is informational only.
     *
     * @param  array<string, mixed>  $ledger
     * @param  array<string, mixed>  $snap
     * @return iterable<object>
     */
    private function orderLedgerRows(array $ledger, array &$snap): iterable
    {
        $t = $ledger['table'];
        $latest = DB::table($t)->max('order_date');
        $snap['latest_order_at'] = $latest ? Carbon::parse($latest)->toIso8601String() : null;
        if ($latest === null) {
            $snap['problems'][] = 'the sales ledger '.$t.' is empty';
        }

        $windowStart = Carbon::today()->subDays(30);   // exactly what FetchShopify{B2C,B2B}Metrics::updatePeriodLabels() uses
        $unlabeled = DB::table($t)->where('order_date', '>=', $windowStart)->where(fn ($q) => $q->whereNull('period')->orWhere('period', '!=', 'l30'))->count();
        if ($unlabeled > 0) {
            $snap['problems'][] = $unlabeled.' order line(s) inside the 30-day window are not labeled L30 (period labels not refreshed)';
        }
        $overlabeled = DB::table($t)->where('period', 'l30')->where('order_date', '<', $windowStart->copy()->subDay())->count();
        if ($overlabeled > 0) {
            $snap['problems'][] = $overlabeled.' order line(s) still labeled L30 are older than the window (period labels not refreshed)';
        }

        return DB::table($t)->where('period', 'l30')->whereNotNull('sku')->where('sku', '!=', '')
            ->where(function ($q) use ($ledger) {
                $q->whereNull('financial_status')->orWhereNotIn('financial_status', $ledger['excluded']);
            })
            ->get(['sku', 'quantity']);
    }

    /**
     * PLS. The table must have rows; freshness comes from the refresh proof (pls_sales.updated_at is NOT used: the sync touches it
     * on every upsert, including on a run that stopped half way). The newest order date is informational only.
     *
     * @param  array<string, mixed>  $ledger
     * @param  array<string, mixed>  $snap
     * @return iterable<object>
     */
    private function plsRows(array $ledger, array &$snap): iterable
    {
        $t = $ledger['table'];
        $latest = DB::table($t)->max('order_date');
        $snap['latest_order_at'] = $latest ? Carbon::parse($latest)->toIso8601String() : null;
        if (DB::table($t)->doesntExist()) {
            $snap['problems'][] = 'the sales ledger '.$t.' is empty';
        }

        [$from, $to] = SoldWindows::localBounds(31, 0);   // today-30 .. now (Pacific), the union of the two existing PLS windows

        return DB::table($t)->whereBetween('order_date', [$from, $to])->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'quantity']);
    }
}
