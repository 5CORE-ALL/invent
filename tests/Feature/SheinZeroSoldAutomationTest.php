<?php

namespace Tests\Feature;

use App\Services\SheinPromotionService;
use App\Services\SheinZeroSoldAutomationService;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Shein 0 Sold Automation (SHEIN sale price): no sale in 30 days and INV > 0 cuts the sale price by the configured %, a sale /
 * INV 0 / the switch going OFF puts the price back, a promotion made elsewhere is never touched, and nothing is cut when the
 * order data or the SHEIN price sync is stale.
 *
 * SAFETY: no database table and no network is used. SHEIN is an in-memory fake (FakeSheinWorld): prices, running promotions and
 * the calls that would be made live in memory, the Product Master rows and the order lines are injected.
 *   vendor/bin/phpunit tests/Feature/SheinZeroSoldAutomationTest.php
 */
class SheinZeroSoldAutomationTest extends TestCase
{
    private FakeSheinWorld $w;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'shein_zero_sold_automation.discount_pct' => 5,
            'shein_zero_sold_automation.max_per_run' => 100,
            'shein_zero_sold_automation.push_chunk' => 25,
            'shein_zero_sold_automation.promo_days' => 3,
            'shein_zero_sold_automation.renew_hours' => 30,
            'shein_zero_sold_automation.max_order_data_age_hours' => 36,
            'shein_zero_sold_automation.max_price_data_age_hours' => 30,
            'shein_zero_sold_automation.skip_below_cost' => true,
            'shein_zero_sold_automation.restore_when_off' => true,
            'shein_zero_sold_automation.external_change_hours' => 24,
            'shein_zero_sold_automation.fail_cooldown_minutes' => 30,
        ]);
        $this->w = new FakeSheinWorld();
    }

    /** @param  array<string, mixed>  $o */
    private function service(array $o = []): SheinZeroSoldAutomationService
    {
        return new class($this->w, $o) extends SheinZeroSoldAutomationService
        {
            public function __construct(private FakeSheinWorld $w, private array $o) {}

            protected function settings(): array
            {
                return [
                    'enabled' => $this->o['enabled'] ?? true,
                    'pct' => $this->o['pct'] ?? 5,
                    'scope' => ! empty($this->o['selected']) ? 'selected' : 'all',
                    'selected_skus' => $this->o['selected'] ?? [],
                ];
            }

            protected function loadRows(): array
            {
                $out = [];
                foreach ($this->w->skus as $sku => $d) {
                    $out[] = ['sku' => $sku, 'key' => Mz::key($sku), 'inv' => $d['inv'], 'lp' => $d['lp'], 'ship' => $d['ship']];
                }

                return $out;
            }

            protected function loadPrices(): array
            {
                return $this->w->prices;
            }

            protected function priceDataAgeHours(): ?float
            {
                return $this->w->priceAge;
            }

            protected function soldMap(): array
            {
                return $this->w->sold;
            }

            protected function orderDataAgeHours(): ?float
            {
                return $this->w->orderAge;
            }

            protected function promoState(): array
            {
                return $this->w->promos;
            }

            protected function pushCuts(array $skus, float $pct, int $endTs): array
            {
                $results = [];
                $applied = 0;
                $failed = 0;
                foreach ($skus as $sku) {
                    $this->w->cuts[] = [$sku, $pct, $endTs];
                    if (in_array($sku, $this->w->failing, true)) {
                        $failed++;
                        $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'SHEIN said no'];

                        continue;
                    }
                    $k = Mz::key($sku);
                    $old = $this->w->promos[$k] ?? null;
                    $base = $old ? (float) $old['base'] : (float) $this->w->prices[$k]['live'];
                    $new = round($base * (1 - $pct / 100), 2);
                    $this->w->prices[$k]['live'] = $new;
                    $this->w->prices[$k]['special'] = $new;
                    $this->w->promos[$k] = [
                        'sku' => $sku, 'pct' => $pct, 'base' => $base, 'promo_price' => $new, 'end' => $endTs, 'changed_outside' => false,
                        'applied_at' => time(), 'source' => Mz::SOURCE,
                    ];
                    $applied++;
                    $results[] = ['sku' => $sku, 'status' => 'ok'];
                }

                return ['applied' => $applied, 'failed' => $failed, 'results' => $results];
            }

            protected function pushRemovals(array $skus): array
            {
                $results = [];
                $removed = 0;
                $failed = 0;
                foreach ($skus as $sku) {
                    $this->w->removals[] = $sku;
                    if (in_array($sku, $this->w->failing, true)) {
                        $failed++;
                        $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'SHEIN said no'];

                        continue;
                    }
                    $k = Mz::key($sku);
                    $base = (float) $this->w->promos[$k]['base'];
                    $this->w->prices[$k]['live'] = $base;
                    $this->w->prices[$k]['special'] = $base;
                    unset($this->w->promos[$k]);
                    $removed++;
                    $results[] = ['sku' => $sku, 'status' => 'ok'];
                }

                return ['removed' => $removed, 'failed' => $failed, 'results' => $results];
            }

            protected function forgetPromos(array $skus): int
            {
                foreach ($skus as $sku) {
                    $this->w->forgotten[] = $sku;
                    unset($this->w->promos[Mz::key($sku)]);
                }

                return count($skus);
            }

            protected function extendPromos(array $skus, int $endTs): int
            {
                foreach ($skus as $sku) {
                    $this->w->extended[] = [$sku, $endTs];
                    $this->w->promos[Mz::key($sku)]['end'] = $endTs;
                }

                return count($skus);
            }

            protected function channelInfo(): array
            {
                return ['take_home' => $this->o['takeHome'] ?? 0.8];
            }

            protected function persistSnapshot(string $kind, array $data): void {}

            protected function recordHistory(int $eligible, int $on): void
            {
                $this->w->history[] = [$eligible, $on];
            }

            protected function loadCooldown(): array
            {
                return $this->w->cooldown;
            }

            protected function saveCooldown(array $cooldown): void
            {
                $this->w->cooldown = array_filter($cooldown, static fn ($t) => $t > time());
            }
        };
    }

    public function test_zero_sold_sku_gets_the_percent_cut_with_an_end_time_and_sold_sku_is_left_alone(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['sold' => 2]);

        $stats = $this->service()->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertCount(1, $this->w->cuts);
        [$sku, $pct, $end] = $this->w->cuts[0];
        $this->assertSame(['A', 5.0], [$sku, $pct]);
        $this->assertGreaterThan(time() + 2 * 86400, $end);
        $this->assertLessThanOrEqual(time() + 4 * 86400, $end);
        $this->assertSame(95.0, $this->w->prices['A']['live']);
        $this->assertSame(Mz::SOURCE, $this->w->promos['A']['source']);
        $this->assertArrayNotHasKey('B', $this->w->promos);
        $this->assertSame([[1, 1]], $this->w->history);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->cuts = [];

        $stats = $this->service()->run();

        $this->assertSame([], $this->w->cuts);
        $this->assertSame([], $this->w->removals);
        $this->assertSame([], $this->w->extended);
        $this->assertSame(1, $stats['in_sync']);
    }

    public function test_a_sku_that_sells_gets_its_old_price_back(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->sold = ['A' => 1];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(['A'], $this->w->removals);
        $this->assertArrayNotHasKey('A', $this->w->promos);
        $this->assertSame(100.0, $this->w->prices['A']['live']);
    }

    public function test_zero_inventory_puts_the_price_back_and_is_never_cut(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['inv' => 0]);
        $this->service()->run();
        $this->assertArrayHasKey('A', $this->w->promos);
        $this->assertArrayNotHasKey('B', $this->w->promos);

        $this->w->skus['A']['inv'] = 0;
        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame([], $this->w->promos);
    }

    public function test_switch_off_puts_every_price_back_and_cuts_none(): void
    {
        $this->w->sku('A', 100)->sku('B', 200);
        $this->service()->run();
        $this->w->sku('C', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->promos);
        $this->assertSame(100.0, $this->w->prices['C']['live']);
    }

    public function test_switch_off_with_nothing_cut_does_nothing(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame('skipped', $stats['status']);
        $this->assertSame([], $this->w->cuts);
        $this->assertSame([], $this->w->removals);
    }

    public function test_dry_run_plans_but_writes_nothing_even_while_off(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);

        $stats = $this->service(['enabled' => false])->run(true);

        $this->assertSame(2, $stats['to_enrol']);
        $this->assertCount(2, $stats['planned']);
        $this->assertSame(95.0, $stats['planned'][0]['cut']);
        $this->assertSame([], $this->w->cuts);
        $this->assertSame([], $this->w->promos);
        $this->assertSame([], $this->w->history);
    }

    public function test_a_promotion_made_elsewhere_is_never_touched(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->promos['A'] = ['sku' => 'A', 'pct' => 10.0, 'base' => 100.0, 'promo_price' => 90.0, 'end' => time() + 86400, 'changed_outside' => false, 'applied_at' => time(), 'source' => 'slab'];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_other_promo']);
        $this->assertSame(['B'], array_column($this->w->cuts, 0));
        $this->assertSame([], $this->w->removals);
        $this->assertSame('slab', $this->w->promos['A']['source']);

        $stats = $this->service(['enabled' => false])->run();   // OFF does not take a slab promotion off either
        $this->assertSame('slab', $this->w->promos['A']['source']);
        $this->assertSame(['B'], $this->w->removals);
    }

    public function test_a_price_somebody_saved_after_our_cut_is_released_and_left_alone_for_a_day(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->promos['A']['changed_outside'] = true;
        $this->w->cuts = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['released']);
        $this->assertSame(['A'], $this->w->forgotten);
        $this->assertSame([], $this->w->cuts);
        $this->assertSame([], $this->w->removals);

        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->cuts);
    }

    public function test_stale_order_data_blocks_new_cuts_but_put_backs_still_run(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->service()->run();
        $this->w->sku('C', 100);
        $this->w->sold = ['A' => 1];
        $this->w->orderAge = 80.0;
        $this->w->cuts = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame([], $this->w->cuts);
        $this->assertSame(1, $stats['deferred']);
        $this->assertStringContainsString('80', (string) $stats['additions_blocked']);
    }

    public function test_stale_price_sync_blocks_new_cuts(): void
    {
        $this->w->sku('A', 100);
        $this->w->priceAge = 50.0;

        $stats = $this->service()->run();

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->cuts);
        $this->assertStringContainsString('price sync', (string) $stats['additions_blocked']);
    }

    public function test_a_removals_only_run_never_cuts(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service()->run(false, true);

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->cuts);
    }

    public function test_skus_that_cannot_be_cut_are_skipped_with_a_reason(): void
    {
        $this->w->sku('BELOW', 100, ['lp' => 70.0, 'ship' => 10.0])        // 95 x 0.8 = 76 < 80
            ->sku('NOLP', 100, ['lp' => 0.0])
            ->sku('NOTLISTED', 100, ['noPrice' => true])
            ->sku('OK', 100);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(1, $stats['skipped_no_cost']);
        $this->assertSame(1, $stats['skipped_not_listed']);
        $this->assertSame(['OK'], array_column($this->w->cuts, 0));
    }

    public function test_a_sku_that_already_has_a_sale_price_is_cut_from_what_it_sells_at(): void
    {
        $this->w->sku('A', 100, ['special' => 80.0]);

        $this->service()->run();

        $this->assertSame(76.0, $this->w->prices['A']['live']);
        $this->assertSame(80.0, $this->w->promos['A']['base']);
    }

    public function test_changing_the_percent_re_prices_from_the_price_before_the_cut(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->cuts = [];

        $stats = $this->service(['pct' => 10])->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(90.0, $this->w->prices['A']['live']);
        $this->assertSame(100.0, $this->w->promos['A']['base']);
    }

    public function test_a_cut_that_is_about_to_end_is_extended_without_a_price_call(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->promos['A']['end'] = time() + 3600 * 10;
        $this->w->cuts = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertSame([], $this->w->cuts);
        $this->assertCount(1, $this->w->extended);
        $this->assertGreaterThan(time() + 2 * 86400, $this->w->promos['A']['end']);
    }

    public function test_selected_scope_cuts_only_those_and_puts_the_rest_back(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service()->run();
        $this->assertCount(3, $this->w->promos);

        $stats = $this->service(['selected' => ['b']])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(['B'], array_keys($this->w->promos));
    }

    public function test_a_rejected_price_is_not_remembered_and_waits_before_the_next_try(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame('partial', $stats['status']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(['B'], array_keys($this->w->promos));

        $this->w->failing = [];
        $this->w->cuts = [];
        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->cuts);
    }

    public function test_a_rejected_put_back_keeps_the_sku_remembered_so_it_is_retried(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->sold = ['A' => 1];
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['failed']);
        $this->assertSame(0, $stats['removed']);
        $this->assertArrayHasKey('A', $this->w->promos);
    }

    public function test_the_per_run_cap_puts_prices_back_first_and_defers_the_rest(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service(['selected' => ['A']])->run();
        $this->w->sold = ['A' => 1];
        $this->w->cuts = [];

        $stats = $this->service()->run(false, false, 1);

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(2, $stats['deferred']);
    }

    public function test_a_cut_on_a_sku_that_left_product_master_is_forgotten_without_a_price_call(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        unset($this->w->skus['A']);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['released']);
        $this->assertSame(1, $stats['orphans']);
        $this->assertSame([], $this->w->removals);
        $this->assertSame([], $this->w->promos);
    }

    public function test_shein_is_a_known_channel_with_its_own_service_and_config(): void
    {
        $this->assertTrue(Mz::known('shein'));
        $this->assertSame('shein_zero_sold_automation', Mz::rowName('shein'));
        $this->assertSame(SheinZeroSoldAutomationService::class, Mz::CHANNELS['shein']['service']);
        $this->assertSame(SheinPromotionService::class, Mz::CHANNELS['shein']['promo']);
        $this->assertSame(100, Mz::cfg('shein', 'max_per_run'));
        $this->assertSame('Shein', Mz::CHANNELS['shein']['label']);
    }
}

/** In-memory SHEIN shop: Product Master rows, synced prices, running promotions, and what the automation sent. */
class FakeSheinWorld
{
    /** @var array<string, array<string, mixed>> */
    public array $skus = [];

    /** @var array<string, array{shop: float, special: float, live: float}> */
    public array $prices = [];

    /** @var array<string, array<string, mixed>> */
    public array $promos = [];

    /** @var array<string, int> */
    public array $sold = [];

    public ?float $orderAge = 2.0;

    public ?float $priceAge = 5.0;

    /** @var list<string> */
    public array $failing = [];

    /** @var list<array<int, mixed>> */
    public array $cuts = [];

    /** @var list<string> */
    public array $removals = [];

    /** @var list<string> */
    public array $forgotten = [];

    /** @var list<array<int, mixed>> */
    public array $extended = [];

    /** @var list<array{0: int, 1: int}> */
    public array $history = [];

    /** @var array<string, int> */
    public array $cooldown = [];

    /** @param  array<string, mixed>  $o */
    public function sku(string $sku, float $price, array $o = []): self
    {
        $this->skus[$sku] = ['inv' => $o['inv'] ?? 10, 'lp' => $o['lp'] ?? 20.0, 'ship' => $o['ship'] ?? 5.0];
        if (! empty($o['sold'])) {
            $this->sold[Mz::key($sku)] = (int) $o['sold'];
        }
        if (empty($o['noPrice'])) {
            $special = (float) ($o['special'] ?? 0);
            $this->prices[Mz::key($sku)] = ['shop' => $price, 'special' => $special, 'live' => $special > 0 ? $special : $price];
        }

        return $this;
    }
}
