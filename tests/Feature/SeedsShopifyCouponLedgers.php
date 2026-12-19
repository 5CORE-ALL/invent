<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

/**
 * The three per-account sales ledgers the strict L30 = 0 rule reads, as MySQL TEMPORARY tables (they shadow the real
 * tables on this test's own connection, so no real data is read or written).
 *
 *   shopify_b2c  -> shopify_b2c_daily_data   shopify_b2b_daily_data (B5C store)   pls -> pls_sales
 *
 * seedHealthyLedgers() writes one fresh, correctly labeled row for an unrelated SKU into each ledger: that is the
 * "sync is alive" evidence, so a SKU with no rows is believed to be L30 = 0.
 */
trait SeedsShopifyCouponLedgers
{
    protected const HEARTBEAT_SKU = 'LEDGER HEARTBEAT';

    protected function createLedgerTables(): void
    {
        foreach (['shopify_b2c_daily_data', 'shopify_b2b_daily_data', 'pls_sales'] as $t) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$t.'`');
        }
        foreach (['shopify_b2c_daily_data', 'shopify_b2b_daily_data'] as $t) {
            DB::statement('CREATE TEMPORARY TABLE `'.$t.'` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `sku` VARCHAR(191) NULL, `quantity` INT NULL,
                `order_date` DATETIME NULL, `financial_status` VARCHAR(32) NULL, `period` VARCHAR(10) NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        }
        DB::statement('CREATE TEMPORARY TABLE `pls_sales` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `sku` VARCHAR(191) NULL, `quantity` INT NULL,
            `order_date` DATETIME NULL, `financial_status` VARCHAR(32) NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
    }

    protected function ledgerTable(string $account): string
    {
        return match ($account) {
            'shopify_b2c' => 'shopify_b2c_daily_data',
            'b5c' => 'shopify_b2b_daily_data',
            'pls' => 'pls_sales',
        };
    }

    protected function seedHealthyLedgers(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            DB::table($this->ledgerTable($a))->truncate();
            $this->sell($a, self::HEARTBEAT_SKU, 1, 0);
            $this->markSalesRefreshed($a);
        }
    }

    /** What a COMPLETE refresh records: the freshness proof the L30 gate trusts. $minutesAgo = when that refresh started. */
    protected function markSalesRefreshed(string $account, int $minutesAgo = 1): void
    {
        $at = now()->subMinutes($minutesAgo)->toDateTimeString();
        DB::table('shopify_coupon_account_states')->updateOrInsert(['account' => $account], [
            'sales_refreshed_at' => $at, 'sales_refresh_attempted_at' => $at, 'sales_refresh_ok' => 1, 'sales_refresh_error' => null,
            'sales_source' => \App\Services\ShopifyCoupons\ShopifyCouponSales::salesSource($account),
            'automation_enabled' => DB::table('shopify_coupon_account_states')->where('account', $account)->value('automation_enabled') ?? 0,
            'consecutive_failures' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function turnAutomation(string $account, bool $on): void
    {
        $this->markSalesRefreshed($account, (int) round((now()->timestamp - (int) strtotime((string) DB::table('shopify_coupon_account_states')->where('account', $account)->value('sales_refreshed_at'))) / 60) ?: 1);
        DB::table('shopify_coupon_account_states')->where('account', $account)->update(['automation_enabled' => $on ? 1 : 0]);
    }

    /** Empty one account's ledger entirely (no heartbeat). */
    protected function emptyLedger(string $account): void
    {
        DB::table($this->ledgerTable($account))->truncate();
    }

    /**
     * One order line for a SKU, $daysAgo days ago, in THIS account's ledger only.
     * B2C / B5C rows carry the sync's period label ('l30' inside the window, like updatePeriodLabels()).
     */
    protected function sell(string $account, string $sku, ?int $qty = 1, int $daysAgo = 1, ?string $status = 'paid', ?string $period = '__auto__'): int
    {
        $when = now()->subDays($daysAgo)->subMinutes($daysAgo === 0 ? 5 : 0);
        $row = ['sku' => $sku, 'quantity' => $qty, 'order_date' => $when->toDateTimeString(), 'financial_status' => $status, 'created_at' => now(), 'updated_at' => now()];
        if ($account !== 'pls') {
            $row['period'] = $period === '__auto__' ? ($daysAgo <= 30 ? 'l30' : ($daysAgo <= 60 ? 'l60' : null)) : $period;
        }

        return (int) DB::table($this->ledgerTable($account))->insertGetId($row);
    }

    /** Make a ledger look stalled: its newest order and (PLS) heartbeat move far into the past. */
    protected function makeLedgerStale(string $account): void
    {
        $t = $this->ledgerTable($account);
        $old = now()->subDays(10)->toDateTimeString();
        $this->markSalesRefreshed($account, 60 * 24 * 10);   // the refresh stamp stops too
        DB::table($t)->update($account === 'pls' ? ['updated_at' => $old, 'order_date' => $old] : ['order_date' => $old]);
        if ($account !== 'pls') {
            DB::table($t)->update(['period' => null]);
        }
    }
}
