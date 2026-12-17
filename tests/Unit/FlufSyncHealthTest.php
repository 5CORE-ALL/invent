<?php

namespace Tests\Unit;

use App\Services\Support\FlufMarketplaceSalesSync;
use App\Services\Support\FlufSyncHealth;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pure rule tests: facts in, alerts out. No database is needed.
 */
class FlufSyncHealthTest extends TestCase
{
    private function config(): array
    {
        return [
            'silent_days' => ['depop' => 5, 'vinted' => 7],
            'proof_gap_days' => 2,
            'sync_stale_minutes' => 150,
            'shopify_stale_hours' => 30,
            'max_consecutive_failures' => 3,
            'reconcile_days' => 14,
        ];
    }

    /** Healthy facts at 2026-12-17 06:00; override pieces per test. */
    private function facts(array $over = [], array $depop = [], array $vinted = []): array
    {
        $ch = fn (array $o) => $o + [
            'last_success_at' => '2026-12-17 05:30:00', 'last_status' => 'success', 'last_error' => null,
            'consecutive_failures' => 0, 'last_tagged_order_date' => '2026-12-16', 'last_sheet_sale_date' => '2026-12-16',
            'missing_from_sheet' => 0, 'export_latest_sale_date' => null,
        ];

        return $over + [
            'now' => Carbon::parse('2026-12-17 06:00:00'),
            'shopify_latest_order_date' => '2026-12-16',
            'shopify_auth_failed_at' => null,
            'channels' => ['depop' => $ch($depop), 'vinted' => $ch($vinted)],
        ];
    }

    private function codes(array $alerts): array
    {
        return array_map(fn ($a) => $a['code'].':'.$a['channel'], $alerts);
    }

    #[Test]
    public function healthy_pipeline_raises_nothing(): void
    {
        $this->assertSame([], (new FlufSyncHealth())->evaluate($this->facts(), $this->config()));
    }

    #[Test]
    public function a_quiet_depop_is_only_a_warning_when_nothing_proves_there_were_sales(): void
    {
        $alerts = (new FlufSyncHealth())->evaluate($this->facts([], ['last_tagged_order_date' => '2026-12-04']), $this->config());

        $this->assertSame(['channel_silent:depop'], $this->codes($alerts));
        $this->assertSame('warning', $alerts[0]['severity']);
        $this->assertStringContainsString('may just be a quiet period', $alerts[0]['message']);
    }

    #[Test]
    public function depop_sales_in_the_export_that_never_reached_shopify_are_critical(): void
    {
        // The real incident: last depop-tagged order 12-04, but the Depop export has sales up to 12-11.
        $alerts = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['last_tagged_order_date' => '2026-12-04', 'export_latest_sale_date' => '2026-12-11']),
            $this->config()
        );

        $this->assertSame(['sales_not_delivered:depop'], $this->codes($alerts));
        $this->assertSame('critical', $alerts[0]['severity']);
        $this->assertStringContainsString('Fluf has stopped creating Depop orders', $alerts[0]['message']);
    }

    #[Test]
    public function export_dates_within_the_proof_gap_are_not_proof(): void
    {
        // Fluf and Depop can disagree on the sale date by a day or two.
        $alerts = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['last_tagged_order_date' => '2026-12-15', 'export_latest_sale_date' => '2026-12-17']),
            $this->config()
        );
        $this->assertSame([], $alerts);
    }

    #[Test]
    public function a_vinted_gap_like_the_genuine_15_day_one_in_november_is_only_a_warning(): void
    {
        $alerts = (new FlufSyncHealth())->evaluate($this->facts([], [], ['last_tagged_order_date' => '2026-12-08']), $this->config());

        $this->assertSame(['channel_silent:vinted'], $this->codes($alerts));
        $this->assertSame('warning', $alerts[0]['severity']);
    }

    #[Test]
    public function a_short_gap_inside_the_limit_is_not_an_alert(): void
    {
        // Normal quiet spells: Depop 5 days, Vinted 7 days are within the limits.
        $alerts = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['last_tagged_order_date' => '2026-12-12'], ['last_tagged_order_date' => '2026-12-10']),
            $this->config()
        );
        $this->assertSame([], $alerts);
    }

    #[Test]
    public function both_channels_silent_is_a_warning_unless_sales_are_proven(): void
    {
        $quiet = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['last_tagged_order_date' => '2026-12-04'], ['last_tagged_order_date' => '2026-12-08']),
            $this->config()
        );
        $byCode = array_column($quiet, 'severity', 'code');
        $this->assertSame('warning', $byCode['fluf_connection_suspected']);
        $this->assertNotContains('critical', array_column($quiet, 'severity'));

        $proven = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['last_tagged_order_date' => '2026-12-04', 'export_latest_sale_date' => '2026-12-11'], ['last_tagged_order_date' => '2026-12-08']),
            $this->config()
        );
        $byCode = array_column($proven, 'severity', 'code');
        $this->assertSame('critical', $byCode['fluf_connection_suspected']);
        $this->assertStringContainsString('reconnect the Depop and Vinted stores', implode(' ', array_column($proven, 'message')));
    }

    #[Test]
    public function stale_shopify_is_reported_as_the_cause_instead_of_blaming_fluf(): void
    {
        $facts = $this->facts(['shopify_latest_order_date' => '2026-12-10'], ['last_tagged_order_date' => '2026-12-04', 'export_latest_sale_date' => '2026-12-11'], ['last_tagged_order_date' => '2026-12-04']);
        $codes = $this->codes((new FlufSyncHealth())->evaluate($facts, $this->config()));

        $this->assertContains('shopify_stale:shopify', $codes);
        $this->assertNotContains('channel_silent:depop', $codes);
        $this->assertNotContains('sales_not_delivered:depop', $codes);
        $this->assertNotContains('fluf_connection_suspected:fluf', $codes);
    }

    #[Test]
    public function expired_shopify_authentication_gives_an_actionable_message(): void
    {
        $facts = $this->facts(['shopify_auth_failed_at' => '2026-12-17 05:12:00']);
        $alerts = (new FlufSyncHealth())->evaluate($facts, $this->config());

        $this->assertSame(['shopify_auth_failed:shopify'], $this->codes($alerts));
        $this->assertStringContainsString('SHOPIFY_ACCESS_TOKEN', $alerts[0]['message']);
        $this->assertStringContainsString('config:cache', $alerts[0]['message']);
    }

    #[Test]
    public function an_old_auth_failure_that_has_since_recovered_is_ignored(): void
    {
        $facts = $this->facts(['shopify_auth_failed_at' => '2026-12-10 05:12:00']);
        $this->assertSame([], (new FlufSyncHealth())->evaluate($facts, $this->config()));
    }

    #[Test]
    public function a_sync_that_did_not_run_is_detected_per_channel(): void
    {
        $alerts = (new FlufSyncHealth())->evaluate($this->facts([], ['last_success_at' => '2026-12-17 01:00:00'], ['last_success_at' => null]), $this->config());

        $this->assertEqualsCanonicalizing(['sync_not_running:depop', 'sync_not_running:vinted'], $this->codes($alerts));
    }

    #[Test]
    public function repeated_failures_alert_with_the_last_error(): void
    {
        $alerts = (new FlufSyncHealth())->evaluate(
            $this->facts([], ['consecutive_failures' => 3, 'last_error' => 'SQLSTATE[HY000] connection refused']),
            $this->config()
        );

        $this->assertSame(['sync_repeated_failures:depop'], $this->codes($alerts));
        $this->assertStringContainsString('connection refused', $alerts[0]['message']);
    }

    #[Test]
    public function two_failures_in_a_row_are_not_yet_an_alert(): void
    {
        $this->assertSame([], (new FlufSyncHealth())->evaluate($this->facts([], ['consecutive_failures' => 2]), $this->config()));
    }

    #[Test]
    public function orders_in_shopify_but_missing_from_the_sales_table_alert(): void
    {
        $alerts = (new FlufSyncHealth())->evaluate($this->facts([], [], ['missing_from_sheet' => 4]), $this->config());

        $this->assertSame(['missing_from_sales_table:vinted'], $this->codes($alerts));
        $this->assertStringContainsString('4 Shopify order line(s)', $alerts[0]['message']);
    }

    #[Test]
    public function channels_are_evaluated_independently(): void
    {
        // Depop sync is broken, Vinted is perfectly healthy: only Depop alerts.
        $alerts = (new FlufSyncHealth())->evaluate($this->facts([], ['last_success_at' => null, 'consecutive_failures' => 5]), $this->config());

        foreach ($alerts as $a) {
            $this->assertSame('depop', $a['channel']);
        }
        $this->assertNotEmpty($alerts);
    }

    #[Test]
    public function secrets_are_scrubbed_from_stored_and_logged_text(): void
    {
        $scrubbed = FlufSyncHealth::scrub('failed with X-Shopify-Access-Token: shpat_abcdef1234567890 and password=hunter2 api_key="k-123"');

        $this->assertStringNotContainsString('abcdef1234567890', $scrubbed);
        $this->assertStringNotContainsString('hunter2', $scrubbed);
        $this->assertStringNotContainsString('k-123', $scrubbed);
        $this->assertStringContainsString('[redacted]', $scrubbed);
    }

    #[Test]
    public function depop_and_vinted_tags_are_detected_whatever_the_capitalisation_or_formatting(): void
    {
        $this->assertSame('depop', FlufMarketplaceSalesSync::channelFor('436413399041', 'depop, depop_482319769021, depop_store_5coreinc'));
        $this->assertSame('depop', FlufMarketplaceSalesSync::channelFor('436413399041', 'Depop, DEPOP_482319769021, Depop_Store_5CoreInc'));
        $this->assertSame('depop', FlufMarketplaceSalesSync::channelFor(null, '  DePoP ,  other '));
        $this->assertSame('vinted', FlufMarketplaceSalesSync::channelFor('Vinted', ''));
        $this->assertSame('vinted', FlufMarketplaceSalesSync::channelFor('436413399041', 'VINTED, vinted_25188434914'));
        // Not a marketplace order, and an order naming both is ambiguous (never guessed).
        $this->assertNull(FlufMarketplaceSalesSync::channelFor('web', 'wholesale'));
        $this->assertNull(FlufMarketplaceSalesSync::channelFor('436413399041', 'depop, vinted'));
        $this->assertNull(FlufMarketplaceSalesSync::channelFor(null, null));
    }

    #[Test]
    public function the_health_check_and_both_syncs_are_on_the_scheduler(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $commands = collect($this->app->make(Schedule::class)->events())
            ->map(fn (Event $e) => (string) $e->command)
            ->implode("\n");

        $this->assertStringContainsString('fluf:sync-sales all --days=7', $commands);
        $this->assertStringContainsString('fluf:sync-sales all --days=60', $commands);
        $this->assertStringContainsString('fluf:health', $commands);
        $this->assertStringContainsString('shopify:sync-orders --days=2', $commands);
    }

    #[Test]
    public function an_expired_shopify_token_fails_clearly_and_is_flagged_for_alerting(): void
    {
        config(['shopify.store_url' => 'example.myshopify.com', 'shopify.access_token' => 'shpat_testtoken']);
        Cache::forget(FlufSyncHealth::CACHE_SHOPIFY_AUTH_FAILED);
        Http::fake(['*' => Http::response(['errors' => 'Invalid API key or access token'], 401)]);

        $this->artisan('shopify:sync-orders', ['--days' => 1])
            ->expectsOutputToContain('Shopify rejected the access token (HTTP 401)')
            ->assertFailed();

        $this->assertNotNull(Cache::get(FlufSyncHealth::CACHE_SHOPIFY_AUTH_FAILED));
        Http::assertSentCount(1); // an auth error is not retried
    }

    #[Test]
    public function shopify_rate_limiting_is_retried_before_the_real_error_is_reported(): void
    {
        config(['shopify.store_url' => 'example.myshopify.com', 'shopify.access_token' => 'shpat_testtoken']);
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => '0'])->push(['errors' => 'bad token'], 401)]);

        $this->artisan('shopify:sync-orders', ['--days' => 1])->assertFailed();

        Http::assertSentCount(2); // 429 was waited out and retried
    }
}
