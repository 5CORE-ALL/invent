<?php

namespace Tests\Feature;

use App\Services\AliexpressZeroSoldAutomationService;
use App\Support\AliexpressZeroSoldAutomation as Zs;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * AliExpress 0 Sold Automation (price cut): no sale in 30 days and INV > 0 cuts the SKU's price by the configured %, a
 * sale / INV 0 / the switch going OFF puts the old price back, a price changed by someone else is never overwritten,
 * and nothing is cut when the live order read fails.
 *
 * SAFETY: no database table and no network is used. AliExpress is an in-memory fake (FakeAliexpressWorld): prices,
 * the S PRC rows and the state of the cut SKUs live in memory, the pricing rows and the order reads are injected.
 * These tests prove the LOGIC against a fake AliExpress, not a live price change.
 *   vendor/bin/phpunit tests/Feature/AliexpressZeroSoldAutomationTest.php
 */
class AliexpressZeroSoldAutomationTest extends TestCase
{
    private FakeAliexpressWorld $w;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'aliexpress_zero_sold_automation.discount_pct' => 5,
            'aliexpress_zero_sold_automation.max_per_run' => 200,
            'aliexpress_zero_sold_automation.push_chunk' => 40,
            'aliexpress_zero_sold_automation.skip_below_cost' => true,
            'aliexpress_zero_sold_automation.restore_when_off' => true,
            'aliexpress_zero_sold_automation.external_change_hours' => 24,
            'aliexpress_zero_sold_automation.fail_cooldown_minutes' => 30,
        ]);
        $this->w = new FakeAliexpressWorld();
    }

    /**
     * @param  array<string, mixed>  $o
     */
    private function service(array $o = []): AliexpressZeroSoldAutomationService
    {
        return new class($this->w, $o) extends AliexpressZeroSoldAutomationService
        {
            public function __construct(private FakeAliexpressWorld $w, private array $o) {}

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
                    $out[] = [
                        'sku' => $sku, 'key' => Zs::key($sku), 'inv' => $d['inv'], 'price' => $this->w->price[$sku],
                        'lp' => $d['lp'], 'ship' => $d['ship'], 'margin' => 0.89, 'pid' => $d['pid'],
                        'listed' => $d['listed'], 'ae_stock' => $d['stock'], 'sprice' => 0.0,
                    ];
                }

                return $out;
            }

            protected function storedSales(): array
            {
                return $this->w->stored;
            }

            protected function recentSales(): array
            {
                return $this->w->live;
            }

            protected function pushPrices(array $updates): array
            {
                $out = [];
                foreach ($updates as $u) {
                    $this->w->pushes[] = [$u['sku'], round($u['price'], 2)];
                    if (in_array($u['sku'], $this->w->failing, true)) {
                        $out[Zs::key($u['sku'])] = ['success' => false, 'error' => 'AliExpress said no'];

                        continue;
                    }
                    $this->w->price[$u['sku']] = round($u['price'], 2);
                    $out[Zs::key($u['sku'])] = ['success' => true, 'error' => null];
                }

                return $out;
            }

            protected function writeSprice(string $sku, ?array $values, ?array $restore = null): array
            {
                $prev = $this->w->sprice[$sku] ?? [];
                if ($restore !== null) {
                    $this->w->sprice[$sku] = $restore;
                } elseif ($values !== null) {
                    $this->w->sprice[$sku] = $values;
                }

                return $prev;
            }

            protected function persistSnapshot(string $kind, array $data): void {}

            protected function persistMembers(array $members): void
            {
                $this->w->members = $members;
            }

            protected function loadMembers(): array
            {
                return $this->w->members;
            }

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

    public function test_zero_sold_sku_gets_the_configured_percent_cut_and_the_old_price_is_remembered(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->stored = Zs::mergeSales(['by_sku' => [], 'by_pid' => []], ['by_sku' => ['B' => 3], 'by_pid' => ['P-B' => ['B' => 3]]]);

        $stats = $this->service()->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(95.0, $this->w->price['A']);
        $this->assertSame(100.0, $this->w->price['B']);   // sold: untouched
        $this->assertSame(100.0, $this->w->members['A']['orig']);
        $this->assertSame(95.0, $this->w->members['A']['cut']);
        $this->assertSame(5.0, (float) $this->w->members['A']['pct']);
        $this->assertSame(95.0, $this->w->sprice['A']['SPRICE']);   // S PRC follows the cut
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
        $this->assertSame(0, $stats['enrolled']);
    }

    public function test_a_sku_that_sells_gets_its_old_price_and_s_prc_back(): void
    {
        $this->w->sku('A', 100);
        $this->w->sprice['A'] = ['SPRICE' => 100.0, 'SGPFT' => 30, 'SROI' => 80];
        $this->service()->run();
        $this->assertSame(95.0, $this->w->price['A']);

        $this->w->stored = ['by_sku' => ['A' => 1], 'by_pid' => ['P-A' => ['A' => 1]]];
        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame([], $this->w->members);
        $this->assertSame(['SPRICE' => 100.0, 'SGPFT' => 30, 'SROI' => 80], $this->w->sprice['A']);
    }

    public function test_a_sale_seen_only_by_the_live_read_puts_the_price_back_and_blocks_a_new_cut(): void
    {
        $this->w->sku('A', 100)->sku('C', 100);
        $this->service()->run();
        $this->assertSame(95.0, $this->w->price['A']);
        $this->w->price['C'] = 100.0;
        unset($this->w->members['C']);
        $this->w->live = ['ok' => true, 'orders' => 4, 'message' => 'OK', 'sales' => ['by_sku' => ['A' => 1, 'C' => 2], 'by_pid' => ['P-A' => ['A' => 1], 'P-C' => ['C' => 2]]]];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame(100.0, $this->w->price['C']);
    }

    public function test_a_sale_booked_under_another_spelling_of_the_sku_protects_every_unmatched_sku_of_that_product(): void
    {
        $this->w->sku('A 10PC', 100, ['pid' => 'P1']);
        $this->w->sku('B', 100, ['pid' => 'P2']);
        // The order line says "A-10PC" (not a SKU we know) for product P1.
        $this->w->stored = ['by_sku' => ['A-10PC' => 1], 'by_pid' => ['P1' => ['A-10PC' => 1]]];

        $stats = $this->service()->run();

        $this->assertSame(100.0, $this->w->price['A 10PC']);   // protected by its product
        $this->assertSame(95.0, $this->w->price['B']);
        $this->assertSame(1, $stats['enrolled']);
    }

    public function test_zero_inventory_puts_the_price_back_and_is_never_cut(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['inv' => 0]);
        $this->service()->run();
        $this->assertSame(95.0, $this->w->price['A']);
        $this->assertSame(100.0, $this->w->price['B']);

        $this->w->skus['A']['inv'] = 0;
        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame([], $this->w->members);
    }

    public function test_switch_off_puts_every_cut_price_back_and_cuts_nothing(): void
    {
        $this->w->sku('A', 100)->sku('B', 200)->sku('C', 50);
        $this->service()->run();
        $this->assertSame(3, count($this->w->members));
        $this->w->sku('D', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame(3, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([100.0, 200.0, 50.0, 100.0], [$this->w->price['A'], $this->w->price['B'], $this->w->price['C'], $this->w->price['D']]);
        $this->assertSame([], $this->w->members);
    }

    public function test_switch_off_with_nothing_cut_does_nothing_at_all(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame('skipped', $stats['status']);
        $this->assertSame([], $this->w->pushes);
        $this->assertSame([], $this->w->history);
    }

    public function test_dry_run_plans_but_writes_nothing_even_while_off(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);

        $stats = $this->service(['enabled' => false])->run(true);

        $this->assertSame(2, $stats['to_enrol']);
        $this->assertCount(2, $stats['planned']);
        $this->assertSame('cut', $stats['planned'][0]['action']);
        $this->assertSame(95.0, $stats['planned'][0]['cut']);
        $this->assertSame([], $this->w->pushes);
        $this->assertSame([], $this->w->members);
        $this->assertSame([], $this->w->history);
    }

    public function test_a_price_changed_by_someone_else_is_never_overwritten(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->assertSame(95.0, $this->w->price['A']);
        $this->w->price['A'] = 80.0;   // somebody pushed their own price
        $this->w->pushes = [];

        $stats = $this->service()->run();
        $this->assertSame([], $this->w->pushes);
        $this->assertSame(1, $stats['released']);
        $this->assertSame([], $this->w->members);

        // And the SKU is left alone for a day: no new cut on the next run either.
        $stats = $this->service()->run();
        $this->assertSame([], $this->w->pushes);
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame(80.0, $this->w->price['A']);
    }

    public function test_when_the_live_order_read_fails_nothing_is_cut_but_put_backs_still_run(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->service()->run();
        $this->w->stored = ['by_sku' => ['A' => 1], 'by_pid' => ['P-A' => ['A' => 1]]];
        $this->w->sku('C', 100);
        $this->w->live = ['ok' => false, 'orders' => 0, 'message' => 'live order read failed: timeout', 'sales' => ['by_sku' => [], 'by_pid' => []]];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);                 // A sold: its price is back
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame(0, $stats['enrolled']);                // C waits
        $this->assertSame(100.0, $this->w->price['C']);
        $this->assertSame(1, $stats['deferred']);
        $this->assertStringContainsString('timeout', (string) $stats['additions_blocked']);
    }

    public function test_a_removals_only_run_never_cuts(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service()->run(false, true);

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->pushes);
    }

    public function test_a_cut_that_would_not_cover_cost_is_skipped(): void
    {
        // 100 x 0.95 x 0.89 = 84.55 < LP 80 + Ship 10
        $this->w->sku('A', 100, ['lp' => 80.0, 'ship' => 10.0])->sku('B', 100, ['lp' => 40.0, 'ship' => 5.0]);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame(95.0, $this->w->price['B']);
    }

    public function test_changing_the_percent_updates_a_cut_sku_from_its_original_price(): void
    {
        $this->w->sku('A', 100);
        $this->w->sprice['A'] = ['SPRICE' => 100.0];
        $this->service()->run();

        $stats = $this->service(['pct' => 10])->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertSame(90.0, $this->w->price['A']);           // 10 % off the ORIGINAL 100, not off 95
        $this->assertSame(100.0, $this->w->members['A']['orig']);
        $this->assertSame(['SPRICE' => 100.0], $this->w->members['A']['prev']);   // the first S PRC is still what comes back

        $this->service(['pct' => 10, 'enabled' => false])->run();
        $this->assertSame(100.0, $this->w->price['A']);
        $this->assertSame(['SPRICE' => 100.0], $this->w->sprice['A']);
    }

    public function test_selected_scope_cuts_only_those_and_puts_back_the_rest(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service()->run();
        $this->assertSame(3, count($this->w->members));

        $stats = $this->service(['selected' => ['b']])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(['B'], array_keys($this->w->members));
        $this->assertSame([100.0, 95.0, 100.0], [$this->w->price['A'], $this->w->price['B'], $this->w->price['C']]);
    }

    public function test_a_rejected_price_is_not_remembered_and_waits_before_the_next_try(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame('partial', $stats['status']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(['B'], array_keys($this->w->members));   // A is not remembered as cut
        $this->assertSame(100.0, $this->w->price['A']);

        $this->w->failing = [];
        $this->w->pushes = [];
        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);          // not hammered at once
        $this->assertSame([], $this->w->pushes);
    }

    public function test_a_rejected_put_back_keeps_the_sku_remembered_so_it_is_retried(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->stored = ['by_sku' => ['A' => 1], 'by_pid' => ['P-A' => ['A' => 1]]];
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['failed']);
        $this->assertSame(0, $stats['removed']);
        $this->assertArrayHasKey('A', $this->w->members);
        $this->assertSame(95.0, $this->w->price['A']);
    }

    public function test_skus_without_aliexpress_stock_or_not_listed_are_skipped(): void
    {
        $this->w->sku('A', 100, ['stock' => 0])->sku('B', 100, ['listed' => false])->sku('C', 100);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_no_stock']);
        $this->assertSame(1, $stats['skipped_not_listed']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(['C'], array_keys($this->w->members));
    }

    public function test_the_per_run_cap_sends_put_backs_first_and_defers_the_rest(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service(['selected' => ['A']])->run();
        $this->assertSame(['A'], array_keys($this->w->members));
        $this->w->stored = ['by_sku' => ['A' => 1], 'by_pid' => ['P-A' => ['A' => 1]]];
        $this->w->pushes = [];

        $stats = $this->service()->run(false, false, 1);

        $this->assertSame(1, $stats['removed']);      // A first
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(2, $stats['deferred']);     // B and C wait
    }

    public function test_a_cut_sku_whose_listing_is_gone_is_forgotten_without_a_push(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->skus['A']['listed'] = false;
        $this->w->pushes = [];

        $stats = $this->service()->run();

        $this->assertSame([], $this->w->pushes);
        $this->assertSame(1, $stats['released']);
        $this->assertSame([], $this->w->members);
    }

    public function test_unfinished_cut_is_retried(): void
    {
        // State says A is cut (orig 100, cut 95) but the price call never went through: the price is still 100.
        $this->w->sku('A', 100);
        $this->w->members = ['A' => ['sku' => 'A', 'product_id' => 'P-A', 'orig' => 100.0, 'cut' => 95.0, 'pct' => 5, 'prev' => null, 'at' => 'x']];

        $stats = $this->service()->run();

        $this->assertSame(95.0, $this->w->price['A']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(95.0, $this->w->members['A']['cut']);
    }

    public function test_sales_helper_ignores_cancelled_orders_and_matches_by_row_key(): void
    {
        $this->assertFalse(Zs::statusCounts('CANCELLED'));
        $this->assertFalse(Zs::statusCounts('order_closed'));
        $this->assertFalse(Zs::statusCounts('Refund pending'));
        $this->assertTrue(Zs::statusCounts('WAIT_SELLER_SEND_GOODS'));
        $this->assertTrue(Zs::statusCounts('FINISH'));

        $sales = ['by_sku' => [], 'by_pid' => []];
        Zs::addSale($sales, "a\u{00a0}b ", 'P1', 2);
        $sold = Zs::soldByRowKey([['sku' => 'A B', 'ae_product_id' => 'P1'], ['sku' => 'Z', 'ae_product_id' => 'P9']], $sales);

        $this->assertSame(2, $sold['A B']);
        $this->assertSame(0, $sold['Z']);
    }
}

/** In-memory AliExpress: SKUs, prices, S PRC rows and the state the service keeps. */
class FakeAliexpressWorld
{
    /** @var array<string, array<string, mixed>> */
    public array $skus = [];

    /** @var array<string, float> */
    public array $price = [];

    /** @var array<string, array<string, mixed>> */
    public array $sprice = [];

    /** @var array<string, array<string, mixed>> */
    public array $members = [];

    /** @var list<array{0: string, 1: float}> */
    public array $pushes = [];

    /** @var list<string> */
    public array $failing = [];

    /** @var list<array{0: int, 1: int}> */
    public array $history = [];

    /** @var array<string, int> */
    public array $cooldown = [];

    /** @var array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>} */
    public array $stored = ['by_sku' => [], 'by_pid' => []];

    /** @var array<string, mixed> */
    public array $live = ['ok' => true, 'orders' => 3, 'message' => 'OK', 'sales' => ['by_sku' => [], 'by_pid' => []]];

    /** @param  array<string, mixed>  $o */
    public function sku(string $sku, float $price, array $o = []): self
    {
        $this->skus[$sku] = [
            'inv' => $o['inv'] ?? 10, 'lp' => $o['lp'] ?? 0.0, 'ship' => $o['ship'] ?? 0.0,
            'pid' => $o['pid'] ?? 'P-'.$sku, 'listed' => $o['listed'] ?? true, 'stock' => $o['stock'] ?? 10,
        ];
        $this->price[$sku] = $price;

        return $this;
    }
}
