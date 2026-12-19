<?php

namespace Tests\Feature;

use App\Services\ReverbZeroSoldAutomationService;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Reverb 0 Sold Automation (listing price cut): no sale in 30 days, INV > 0 and a live listing cut the price by the configured %,
 * a sale / INV 0 / the switch going OFF puts the old price back, a price somebody changed after our cut is never overwritten,
 * and nothing is cut when the Reverb product data is stale.
 *
 * SAFETY: no database table and no network is used. Reverb is an in-memory fake (FakeReverbWorld): listing prices, the remembered
 * cuts and the price calls live in memory, the Product Master rows and the sales are injected.
 *   vendor/bin/phpunit tests/Feature/ReverbZeroSoldAutomationTest.php
 */
class ReverbZeroSoldAutomationTest extends TestCase
{
    private FakeReverbWorld $w;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'reverb_zero_sold_automation.discount_pct' => 5,
            'reverb_zero_sold_automation.max_per_run' => 100,
            'reverb_zero_sold_automation.max_data_age_hours' => 36,
            'reverb_zero_sold_automation.skip_below_cost' => true,
            'reverb_zero_sold_automation.restore_when_off' => true,
            'reverb_zero_sold_automation.external_change_hours' => 24,
            'reverb_zero_sold_automation.fail_cooldown_minutes' => 30,
            'reverb_zero_sold_automation.sleep_ms' => 0,
        ]);
        $this->w = new FakeReverbWorld();
    }

    /** @param  array<string, mixed>  $o */
    private function service(array $o = []): ReverbZeroSoldAutomationService
    {
        return new class($this->w, $o) extends ReverbZeroSoldAutomationService
        {
            public function __construct(private FakeReverbWorld $w, private array $o) {}

            protected function settings(): array
            {
                return [
                    'enabled' => $this->o['enabled'] ?? true,
                    'pct' => $this->o['pct'] ?? 5,
                    'scope' => ! empty($this->o['selected']) ? 'selected' : 'all',
                    'selected_skus' => $this->o['selected'] ?? [],
                ];
            }

            protected function takeHome(): float
            {
                return $this->o['takeHome'] ?? 0.8;
            }

            protected function loadRows(): array
            {
                $out = [];
                foreach ($this->w->skus as $sku => $d) {
                    $out[] = ['sku' => $sku, 'key' => Mz::key($sku)] + $d + ['price' => $this->w->prices[$sku] ?? 0.0];
                }

                return $out;
            }

            protected function soldMap(): array
            {
                return $this->w->sold;
            }

            protected function dataAgeHours(): ?float
            {
                return $this->w->dataAge;
            }

            protected function loadMembers(): array
            {
                $out = [];
                foreach ($this->w->members as $sku => $m) {
                    $out[Mz::key($sku)] = ['sku' => $sku] + $m;
                }

                return $out;
            }

            protected function pushPrice(string $sku, float $price): array
            {
                $this->w->pushes[] = [$sku, $price];
                if (in_array($sku, $this->w->failing, true)) {
                    return ['success' => false, 'message' => 'Reverb said no'];
                }
                $this->w->prices[$sku] = $price;

                return ['success' => true, 'message' => 'ok'];
            }

            protected function saveCut(string $sku, float $pct, float $base, float $cut, float $takeHome, float $lp, float $ship): void
            {
                $this->w->members[$sku] = ['pct' => $pct, 'base' => $base, 'price' => $cut, 'at' => time(), 'was_manual' => false, 'prev' => []];
            }

            protected function saveRestore(string $sku, ?float $base): void
            {
                $this->w->restores[] = [$sku, $base];
                unset($this->w->members[$sku]);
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

            protected function pause(): void {}
        };
    }

    public function test_zero_sold_live_sku_gets_the_percent_cut_and_a_sold_sku_is_left_alone(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['r_l30' => 2])->sku('C', 100, ['sold' => 1]);

        $stats = $this->service()->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame([['A', 95.0]], $this->w->pushes);
        $this->assertSame(100.0, $this->w->members['A']['base']);
        $this->assertSame(95.0, $this->w->members['A']['price']);
        $this->assertSame(['A'], array_keys($this->w->members));
        $this->assertSame([[1, 1]], $this->w->history);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->pushes = [];

        $stats = $this->service()->run();

        $this->assertSame([], $this->w->pushes);
        $this->assertSame(1, $stats['in_sync']);
    }

    public function test_a_sku_that_sells_gets_its_old_price_back(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->sold = ['A' => 1];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(100.0, $this->w->prices['A']);
        $this->assertSame([['A', 100.0]], $this->w->restores);
        $this->assertSame([], $this->w->members);
    }

    public function test_the_sales_count_of_the_page_also_puts_the_price_back(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->skus['A']['r_l30'] = 1;      // RV L30 says it sold (daily Reverb fetch)

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(100.0, $this->w->prices['A']);
    }

    public function test_zero_inventory_puts_the_price_back_and_is_never_cut(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['inv' => 0]);
        $this->service()->run();
        $this->assertSame(['A'], array_keys($this->w->members));

        $this->w->skus['A']['inv'] = 0;
        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame([], $this->w->members);
    }

    public function test_only_live_listings_are_cut(): void
    {
        $this->w->sku('LIVE', 100)->sku('SOLD', 100, ['state' => 'sold'])->sku('ENDED', 100, ['state' => 'ended'])->sku('NOPRICE', 0);

        $stats = $this->service()->run();

        $this->assertSame([['LIVE', 95.0]], $this->w->pushes);
        $this->assertSame(3, $stats['skipped_not_listed']);
    }

    public function test_switch_off_puts_every_price_back_and_cuts_none(): void
    {
        $this->w->sku('A', 100)->sku('B', 200);
        $this->service()->run();
        $this->w->sku('C', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->members);
        $this->assertSame(100.0, $this->w->prices['C']);
        $this->assertSame(200.0, $this->w->prices['B']);
    }

    public function test_switch_off_with_nothing_cut_does_nothing(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame('skipped', $stats['status']);
        $this->assertSame([], $this->w->pushes);
    }

    public function test_dry_run_plans_but_writes_nothing_even_while_off(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);

        $stats = $this->service(['enabled' => false])->run(true);

        $this->assertSame(2, $stats['to_enrol']);
        $this->assertCount(2, $stats['planned']);
        $this->assertSame(95.0, $stats['planned'][0]['cut']);
        $this->assertSame([], $this->w->pushes);
        $this->assertSame([], $this->w->members);
        $this->assertSame([], $this->w->history);
    }

    public function test_a_price_somebody_changed_after_our_cut_is_released_and_left_alone_for_a_day(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->prices['A'] = 80.0;          // changed on Reverb
        $this->w->pushes = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['released']);
        $this->assertSame([['A', null]], $this->w->restores);     // forgotten, nothing pushed
        $this->assertSame([], $this->w->pushes);
        $this->assertSame([], $this->w->members);

        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->pushes);
    }

    public function test_stale_reverb_data_blocks_new_cuts_but_put_backs_still_run(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->service()->run();
        $this->w->sku('C', 100);
        $this->w->sold = ['A' => 1];
        $this->w->dataAge = 80.0;
        $this->w->pushes = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame([['A', 100.0]], $this->w->pushes);
        $this->assertSame(1, $stats['deferred']);
        $this->assertStringContainsString('80', (string) $stats['additions_blocked']);
    }

    public function test_a_removals_only_run_never_cuts(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service()->run(false, true);

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->pushes);
    }

    public function test_skus_that_cannot_be_cut_are_skipped_with_a_reason(): void
    {
        $this->w->sku('BELOW', 100, ['lp' => 70.0, 'ship' => 10.0])        // 95 x 0.8 = 76 < 80
            ->sku('NOLP', 100, ['lp' => 0.0])
            ->sku('OK', 100);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(1, $stats['skipped_no_cost']);
        $this->assertSame([['OK', 95.0]], $this->w->pushes);
    }

    public function test_changing_the_percent_re_prices_from_the_price_before_the_cut(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->pushes = [];

        $stats = $this->service(['pct' => 10])->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([['A', 90.0]], $this->w->pushes);
        $this->assertSame(100.0, $this->w->members['A']['base']);
    }

    public function test_selected_scope_cuts_only_those_and_puts_the_rest_back(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service()->run();
        $this->assertCount(3, $this->w->members);

        $stats = $this->service(['selected' => ['b']])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(['B'], array_keys($this->w->members));
    }

    public function test_a_rejected_price_is_not_remembered_and_waits_before_the_next_try(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame('partial', $stats['status']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(['B'], array_keys($this->w->members));

        $this->w->failing = [];
        $this->w->pushes = [];
        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->pushes);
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
        $this->assertArrayHasKey('A', $this->w->members);
    }

    public function test_the_per_run_cap_puts_prices_back_first_and_defers_the_rest(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service(['selected' => ['A']])->run();
        $this->w->sold = ['A' => 1];
        $this->w->pushes = [];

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
        $this->w->pushes = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['released']);
        $this->assertSame(1, $stats['orphans']);
        $this->assertSame([], $this->w->pushes);
        $this->assertSame([], $this->w->members);
    }

    public function test_reverb_is_a_known_channel_with_its_own_service_and_config(): void
    {
        $this->assertTrue(Mz::known('reverb'));
        $this->assertSame('reverb_zero_sold_automation', Mz::rowName('reverb'));
        $this->assertSame(ReverbZeroSoldAutomationService::class, Mz::CHANNELS['reverb']['service']);
        $this->assertSame(100, Mz::cfg('reverb', 'max_per_run'));
        $this->assertInstanceOf(ReverbZeroSoldAutomationService::class, Mz::service('reverb'));
    }
}

/** In-memory Reverb shop: Product Master rows, listing prices, remembered cuts, and what the automation sent. */
class FakeReverbWorld
{
    /** @var array<string, array<string, mixed>> */
    public array $skus = [];

    /** @var array<string, float> */
    public array $prices = [];

    /** @var array<string, array<string, mixed>> */
    public array $members = [];

    /** @var array<string, int> */
    public array $sold = [];

    public ?float $dataAge = 2.0;

    /** @var list<string> */
    public array $failing = [];

    /** @var list<array{0: string, 1: float}> */
    public array $pushes = [];

    /** @var list<array{0: string, 1: ?float}> */
    public array $restores = [];

    /** @var list<array{0: int, 1: int}> */
    public array $history = [];

    /** @var array<string, int> */
    public array $cooldown = [];

    /** @param  array<string, mixed>  $o */
    public function sku(string $sku, float $price, array $o = []): self
    {
        $this->skus[$sku] = [
            'inv' => $o['inv'] ?? 10, 'lp' => $o['lp'] ?? 20.0, 'ship' => $o['ship'] ?? 5.0,
            'state' => $o['state'] ?? 'live', 'listing_id' => '1', 'r_l30' => $o['r_l30'] ?? 0,
        ];
        $this->prices[$sku] = $price;
        if (! empty($o['sold'])) {
            $this->sold[$sku] = (int) $o['sold'];
        }

        return $this;
    }
}
