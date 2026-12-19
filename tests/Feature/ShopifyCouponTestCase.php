<?php

namespace Tests\Feature;

use App\Models\ShopifyCoupon;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Services\ShopifyCoupons\ShopifyCouponClient;
use App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shared fixture for the Shopify coupon tests: three DIFFERENT fake stores (host, token, variant ids), TEMPORARY tables that
 * shadow the real ones on this test's own connection, and per-account sales ledgers. No real Shopify call and no real
 * data can be touched.
 */
abstract class ShopifyCouponTestCase extends TestCase
{
    use SeedsShopifyCouponLedgers;

    protected const SCOPES_OK = ['read_products', 'write_discounts', 'read_discounts'];

    protected FakeShopifyCoupons $shopify;

    /** @var list<int> */
    protected array $sleeps = [];

    /** @var list<array<string, mixed>> every sales-refresh job the (faked) refresher was asked to run */
    protected array $refreshJobs = [];

    /** @return array<string, array{host: string, token: string, variants: array<string, string>}> */
    protected static function stores(): array
    {
        return [
            'shopify_b2c' => ['host' => 'b2c-test.myshopify.com', 'token' => 'tok-b2c-SECRET', 'variants' => [
                'gid://shopify/ProductVariant/1001' => 'CS 04 2W', 'gid://shopify/ProductVariant/1002' => 'CS 05 2W', 'gid://shopify/ProductVariant/1003' => 'ONLY B2C']],
            'pls' => ['host' => 'pls-test.myshopify.com', 'token' => 'tok-pls-SECRET', 'variants' => [
                'gid://shopify/ProductVariant/2001' => 'CS 04 2W', 'gid://shopify/ProductVariant/2002' => 'CS 05 2W']],
            'b5c' => ['host' => 'b5c-test.myshopify.com', 'token' => 'tok-b5c-SECRET', 'variants' => [
                'gid://shopify/ProductVariant/3001' => 'CS 04 2W', 'gid://shopify/ProductVariant/3002' => 'WF 8120']],
        ];
    }

    /** @return array<string, array{0: string}> */
    public static function accounts(): array
    {
        return ['Shopify B2C' => ['shopify_b2c'], 'Shopify PLS' => ['pls'], 'Shopify B5C' => ['b5c']];
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! app()->environment('testing')) {
            $this->markTestSkipped('Needs MySQL and APP_ENV=testing.');
        }

        $this->createLedgerTables();
        foreach (['shopify_coupon_audit_logs', 'shopify_coupon_items', 'shopify_coupons', 'shopify_coupon_account_states', 'shopify_skus', 'shopify_catalog_variants'] as $t) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$t.'`');
        }
        DB::statement('CREATE TEMPORARY TABLE `shopify_coupons` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `account` VARCHAR(16) NOT NULL, `shop_domain` VARCHAR(191) NOT NULL, `code` VARCHAR(64) NOT NULL,
            `title` VARCHAR(255) NOT NULL, `discount_id` VARCHAR(191) NULL, `percentage` DECIMAL(5,2) NOT NULL, `starts_at` DATETIME NOT NULL, `ends_at` DATETIME NULL,
            `usage_limit` INT UNSIGNED NULL, `applies_once_per_customer` TINYINT(1) NOT NULL DEFAULT 0, `desired_state` VARCHAR(16) NOT NULL DEFAULT \'active\',
            `shopify_status` VARCHAR(24) NULL, `sync_status` VARCHAR(16) NOT NULL DEFAULT \'pending\', `last_verified_at` DATETIME NULL, `last_error` TEXT NULL,
            `last_error_kind` VARCHAR(32) NULL, `usage_count` INT UNSIGNED NULL, `usage_checked_at` DATETIME NULL, `created_by` VARCHAR(191) NULL,
            `auto_deactivated_at` DATETIME NULL, `auto_deactivated_ends_at` DATETIME NULL,
            `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
            UNIQUE KEY `uq_code` (`account`, `code`), UNIQUE KEY `uq_disc` (`account`, `discount_id`))');
        DB::statement('CREATE TEMPORARY TABLE `shopify_coupon_items` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `shopify_coupon_id` BIGINT UNSIGNED NOT NULL, `account` VARCHAR(16) NOT NULL, `sku` VARCHAR(191) NOT NULL,
            `variant_gid` VARCHAR(191) NOT NULL, `product_gid` VARCHAR(191) NULL, `state` VARCHAR(16) NOT NULL DEFAULT \'pending\', `verified_at` DATETIME NULL,
            `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, UNIQUE KEY `uq_item` (`shopify_coupon_id`, `variant_gid`))');
        DB::statement('CREATE TEMPORARY TABLE `shopify_coupon_audit_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `account` VARCHAR(16) NOT NULL, `shopify_coupon_id` BIGINT UNSIGNED NULL, `code` VARCHAR(64) NULL,
            `action` VARCHAR(32) NOT NULL, `ok` TINYINT(1) NOT NULL DEFAULT 0, `dry_run` TINYINT(1) NOT NULL DEFAULT 0, `kind` VARCHAR(32) NULL, `message` TEXT NULL,
            `details` JSON NULL, `actor` VARCHAR(191) NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        DB::statement('CREATE TEMPORARY TABLE `shopify_coupon_account_states` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `account` VARCHAR(16) NOT NULL, `automation_enabled` TINYINT(1) NOT NULL DEFAULT 0, `automation_changed_by` VARCHAR(191) NULL,
            `automation_changed_at` DATETIME NULL, `sales_refreshed_at` DATETIME NULL, `sales_refresh_attempted_at` DATETIME NULL, `sales_refresh_ok` TINYINT(1) NULL, `sales_refresh_error` TEXT NULL,
            `sales_refresh_days` SMALLINT UNSIGNED NULL, `sales_source` VARCHAR(24) NULL, `reconcile_started_at` DATETIME NULL, `reconcile_finished_at` DATETIME NULL, `reconcile_ok_at` DATETIME NULL, `reconcile_ok` TINYINT(1) NULL,
            `reconcile_mode` VARCHAR(8) NULL, `reconcile_error` TEXT NULL, `reconcile_summary` JSON NULL, `consecutive_failures` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, UNIQUE KEY `uq_account` (`account`))');
        // Local SKU -> variant hints. B2C: shopify_skus. PLS: shopify_catalog_variants (store=pls). B5C has none.
        DB::statement('CREATE TEMPORARY TABLE `shopify_skus` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `sku` VARCHAR(191) NULL, `variant_id` VARCHAR(191) NULL)');
        DB::statement('CREATE TEMPORARY TABLE `shopify_catalog_variants` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `store` VARCHAR(32) NOT NULL,
            `shopify_catalog_product_id` BIGINT UNSIGNED NULL, `shopify_variant_id` VARCHAR(64) NULL, `shopify_product_id` VARCHAR(64) NULL, `sku` VARCHAR(191) NULL,
            `variant_title` VARCHAR(191) NULL, `price` DECIMAL(10,2) NULL, `position` INT NULL, `inventory_quantity` INT NULL, `synced_at` TIMESTAMP NULL,
            `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        foreach ([['CS 04 2W', '1001'], ['CS 05 2W', '1002'], ['ONLY B2C', '1003'], ['STALE SKU', '999']] as [$sku, $v]) {
            DB::table('shopify_skus')->insert(['sku' => $sku, 'variant_id' => $v]);
        }
        foreach ([['CS 04 2W', '2001'], ['CS 05 2W', '2002']] as [$sku, $v]) {
            DB::table('shopify_catalog_variants')->insert(['store' => 'pls', 'shopify_variant_id' => $v, 'sku' => $sku]);
        }

        // credentials: three DIFFERENT stores and tokens
        config([
            'services.shopify.store_url' => self::stores()['shopify_b2c']['host'], 'services.shopify.domain' => null,
            'services.shopify.access_token' => self::stores()['shopify_b2c']['token'], 'services.shopify.password' => null,
            'services.prolightsounds.domain' => self::stores()['pls']['host'], 'services.prolightsounds.store_url' => self::stores()['pls']['host'],
            'services.prolightsounds.access_token' => self::stores()['pls']['token'], 'services.prolightsounds.password' => null,
            'services.prolightsounds.client_id' => null, 'services.prolightsounds.client_secret' => null,
            'services.shopify_b5c.domain' => self::stores()['b5c']['host'], 'services.shopify_b5c.access_token' => self::stores()['b5c']['token'], 'services.shopify_b5c.password' => null,
            'shopify_coupons.live_writes' => false,
            // the existing suites exercise all three accounts; the deployment default (B2C + PLS only) has its own tests
            'shopify_coupons.deployed_accounts' => ['shopify_b2c', 'pls', 'b5c'],
            'shopify_coupons.live_scope' => [],
            'shopify_coupons.retry_times' => 4,
            'shopify_coupons.automation.retry_sleep_ms' => 0,
            'shopify_coupons.automation.retries' => 2,
            // B5C needs its authoritative sales source confirmed; the tests confirm the one the app reads (the Shopify B5C store: no B2B API key here)
            'shopify_coupons.b5c.confirmed_sales_source' => 'shopify_b5c',
            'services.b5cb2b.api_key' => '',
        ]);
        Cache::flush();
        $this->seedHealthyLedgers();   // needs the state table above

        $this->sleeps = [];
        ShopifyCouponClient::useSleeper(function (int $us) {
            $this->sleeps[] = $us;
        });

        // The sales refresh re-ingests orders through the real sync commands. Tests replace that with a recorder that succeeds
        // (the real ingest has its own tests); a test that needs a failure or a sale landing during the refresh installs its own.
        $this->refreshJobs = [];
        ShopifyCouponSalesRefresher::useRunner(function (array $job) {
            $this->refreshJobs[] = $job;

            return ['ok' => true, 'message' => null];
        });
        ShopifyCouponAutomation::useSleeper(function (int $us) {
            $this->sleeps[] = $us;
        });

        $this->shopify = new FakeShopifyCoupons();
        foreach (self::stores() as $s) {
            $this->shopify->addStore($s['host'], $s['token'], self::SCOPES_OK, $s['variants']);
        }
        $this->shopify->install();
    }

    protected function tearDown(): void
    {
        ShopifyCouponClient::useSleeper(null);
        ShopifyCouponSalesRefresher::useRunner(null);
        ShopifyCouponAutomation::useSleeper(null);
        parent::tearDown();
    }

    protected function svc(): ShopifyCouponService
    {
        return app(ShopifyCouponService::class);
    }

    protected function live(): void
    {
        config(['shopify_coupons.live_writes' => true]);
    }

    protected function host(string $account): string
    {
        return self::stores()[$account]['host'];
    }

    /** @return array<string, mixed> */
    protected function make(string $account = 'shopify_b2c', string $code = 'SAVE05OFF', array $skus = ['CS 04 2W'], float $pct = 5): array
    {
        $this->live();

        return $this->svc()->create($account, ['code' => $code, 'percentage' => $pct, 'skus' => $skus, 'ends_at' => now()->addDays(30)->toIso8601String()], 'tester@example.com');
    }

    protected function couponId(string $account = 'shopify_b2c', string $code = 'SAVE05OFF'): int
    {
        return (int) ShopifyCoupon::query()->where('account', $account)->where('code', $code)->value('id');
    }
}
