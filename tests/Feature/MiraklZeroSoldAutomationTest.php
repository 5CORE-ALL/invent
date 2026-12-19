<?php

namespace Tests\Feature;

use App\Services\BestBuyPromotionService;
use App\Services\MiraklZeroSoldAutomationService;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Best Buy / Macy's 0 Sold Automation (Mirakl discount price): no sale in 30 days and INV > 0 puts a discount of the
 * configured % on the SKU, a sale / INV 0 / the switch going OFF takes it off, a discount made elsewhere is never
 * touched, and nothing is discounted when the live offer read fails or the order data is stale.
 *
 * SAFETY: no database table and no network is used. The marketplace is an in-memory fake (FakeMiraklWorld): offers,
 * running promotions and the price files live in memory, the Product Master rows and the order lines are injected.
 * These tests prove the LOGIC against a fake marketplace, not a live change.
 *   vendor/bin/phpunit tests/Feature/MiraklZeroSoldAutomationTest.php
 */
class MiraklZeroSoldAutomationTest extends TestCase
{
    private FakeMiraklWorld $w;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'mirakl_zero_sold_automation.discount_pct' => 5,
            'mirakl_zero_sold_automation.max_per_run' => 200,
            'mirakl_zero_sold_automation.push_chunk' => 300,
            'mirakl_zero_sold_automation.promo_days' => 3,
            'mirakl_zero_sold_automation.renew_hours' => 30,
            'mirakl_zero_sold_automation.max_order_data_age_hours' => 36,
            'mirakl_zero_sold_automation.skip_below_cost' => true,
            'mirakl_zero_sold_automation.restore_when_off' => true,
            'mirakl_zero_sold_automation.external_change_hours' => 24,
            'mirakl_zero_sold_automation.fail_cooldown_minutes' => 30,
        ]);
        $this->w = new FakeMiraklWorld();
    }

    /** @param  array<string, mixed>  $o */
    private function service(array $o = [], string $channel = 'bestbuy'): MiraklZeroSoldAutomationService
    {
        return new class($channel, $this->w, $o) extends MiraklZeroSoldAutomationService
        {
            public function __construct(string $channel, private FakeMiraklWorld $w, private array $o)
            {
                parent::__construct($channel);
            }

            protected function promo(): BestBuyPromotionService
            {
                return new class extends BestBuyPromotionService
                {
                    public function __construct() {}
                };
            }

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

            protected function readOffers(): array
            {
                if ($this->w->offersFail) {
                    return ['ok' => false, 'message' => 'live offer read failed: HTTP 500', 'offers' => []];
                }

                return ['ok' => true, 'message' => 'OK', 'offers' => array_values($this->w->offers)];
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

            protected function pushDiscounts(array $ready, float $pct, int $endTs): array
            {
                $results = [];
                $applied = 0;
                $failed = 0;
                foreach ($ready as $r) {
                    $this->w->discountPushes[] = [$r['sku'], $r['base'], $r['new_price'], $endTs];
                    if (in_array($r['sku'], $this->w->failing, true)) {
                        $failed++;
                        $results[] = ['sku' => $r['sku'], 'status' => 'failed', 'message' => 'Mirakl said no'];

                        continue;
                    }
                    $nk = strtoupper($r['sku']);
                    $o = &$this->w->offers[$r['sku']];
                    $o['discount'] = $r['new_price'];
                    $o['regular'] = $r['base'];
                    $o['price'] = $r['new_price'];
                    $o['disc_end'] = $endTs;
                    $this->w->promos[$nk] = [
                        'sku' => $r['sku'], 'pct' => $pct, 'base' => $r['base'], 'promo_price' => $r['new_price'], 'end' => $endTs,
                        'ended' => false, 'applied_at' => time(), 'source' => Mz::SOURCE,
                    ];
                    unset($o);
                    $applied++;
                    $results[] = ['sku' => $r['sku'], 'status' => 'ok'];
                }

                return ['applied' => $applied, 'failed' => $failed, 'results' => $results];
            }

            protected function pushRemovals(array $skus, array $bases): array
            {
                $results = [];
                $removed = 0;
                $failed = 0;
                foreach ($skus as $sku) {
                    $this->w->removals[] = [$sku, $bases[strtoupper($sku)] ?? null];
                    if (in_array($sku, $this->w->failing, true)) {
                        $failed++;
                        $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'Mirakl said no'];

                        continue;
                    }
                    unset($this->w->promos[strtoupper($sku)]);
                    $o = &$this->w->offers[$sku];
                    $o['discount'] = null;
                    $o['price'] = $bases[strtoupper($sku)] ?? $o['regular'];
                    $o['regular'] = $o['price'];
                    unset($o);
                    $removed++;
                    $results[] = ['sku' => $sku, 'status' => 'ok'];
                }

                return ['removed' => $removed, 'failed' => $failed, 'results' => $results];
            }

            protected function forgetPromos(array $skus): int
            {
                foreach ($skus as $sku) {
                    $this->w->forgotten[] = $sku;
                    unset($this->w->promos[strtoupper($sku)]);
                }

                return count($skus);
            }

            protected function cleanupEndedPromos(): int
            {
                return 0;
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

    public function test_zero_sold_sku_gets_the_configured_percent_discount_with_an_end_date_and_sold_sku_is_left_alone(): void
    {
        $this->w->sku('A', 100)->sku('B', 100, ['sold' => 2]);

        $stats = $this->service()->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertCount(1, $this->w->discountPushes);
        [$sku, $base, $price, $end] = $this->w->discountPushes[0];
        $this->assertSame(['A', 100.0, 95.0], [$sku, $base, $price]);
        $this->assertGreaterThan(time() + 2 * 86400, $end);          // ends a few days away, not never
        $this->assertLessThanOrEqual(time() + 4 * 86400, $end);
        $this->assertSame(Mz::SOURCE, $this->w->promos['A']['source']);
        $this->assertArrayNotHasKey('B', $this->w->promos);
        $this->assertSame([[1, 1]], $this->w->history);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->discountPushes = [];

        $stats = $this->service()->run();

        $this->assertSame([], $this->w->discountPushes);
        $this->assertSame([], $this->w->removals);
        $this->assertSame(1, $stats['in_sync']);
    }

    public function test_a_sku_that_sells_gets_its_discount_taken_off_at_the_live_regular_price(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->offers['A']['regular'] = 110.0;     // the regular price moved while the discount ran
        $this->w->sold = ['A' => 1];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame([['A', 110.0]], $this->w->removals);
        $this->assertArrayNotHasKey('A', $this->w->promos);
        $this->assertNull($this->w->offers['A']['discount']);
    }

    public function test_zero_inventory_takes_the_discount_off_and_is_never_discounted(): void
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

    public function test_switch_off_takes_every_discount_of_this_automation_off_and_adds_none(): void
    {
        $this->w->sku('A', 100)->sku('B', 200);
        $this->service()->run();
        $this->w->sku('C', 100);

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->promos);
        $this->assertSame(100.0, $this->w->offers['C']['price']);
    }

    public function test_switch_off_with_nothing_discounted_does_nothing_and_does_not_even_read_the_offers(): void
    {
        $this->w->sku('A', 100);
        $this->w->offersFail = true;

        $stats = $this->service(['enabled' => false])->run();

        $this->assertSame('skipped', $stats['status']);
        $this->assertSame([], $this->w->discountPushes);
        $this->assertSame([], $this->w->removals);
    }

    public function test_dry_run_plans_but_writes_nothing_even_while_off(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);

        $stats = $this->service(['enabled' => false])->run(true);

        $this->assertSame(2, $stats['to_enrol']);
        $this->assertCount(2, $stats['planned']);
        $this->assertSame(95.0, $stats['planned'][0]['cut']);
        $this->assertSame([], $this->w->discountPushes);
        $this->assertSame([], $this->w->promos);
        $this->assertSame([], $this->w->history);
    }

    public function test_a_discount_that_already_exists_on_the_marketplace_is_never_touched(): void
    {
        // A: a discount set in Seller Center (not ours). B: a running promotion from another source (slab / manual).
        $this->w->sku('A', 100, ['discount' => 90.0])->sku('B', 100)->sku('C', 100);
        $this->w->promos['B'] = ['sku' => 'B', 'pct' => 10.0, 'base' => 100.0, 'promo_price' => 90.0, 'end' => time() + 86400, 'ended' => false, 'applied_at' => time(), 'source' => 'slab'];

        $stats = $this->service()->run();

        $this->assertSame(2, $stats['skipped_other_promo']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(['C'], array_column($this->w->discountPushes, 0));
        $this->assertSame([], $this->w->removals);
        $this->assertSame('slab', $this->w->promos['B']['source']);
    }

    public function test_an_expired_discount_on_the_offer_does_not_block_a_new_one(): void
    {
        $this->w->sku('A', 100, ['discount' => 90.0, 'disc_end' => time() - 86400]);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['enrolled']);
    }

    public function test_a_discount_somebody_changed_is_released_and_the_sku_is_left_alone_for_a_day(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->offers['A']['discount'] = 80.0;      // changed in Seller Center
        $this->w->discountPushes = [];

        $stats = $this->service()->run();
        $this->assertSame(1, $stats['released']);
        $this->assertSame(['A'], $this->w->forgotten);
        $this->assertSame([], $this->w->discountPushes);
        $this->assertSame([], $this->w->removals);

        $stats = $this->service()->run();   // not discounted again for a day (and the 80.0 discount is foreign now)
        $this->assertSame([], $this->w->discountPushes);
    }

    public function test_a_discount_somebody_removed_is_released_and_not_added_again_for_a_day(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->offers['A']['discount'] = null;      // removed in Seller Center
        $this->w->discountPushes = [];

        $stats = $this->service()->run();
        $this->assertSame(1, $stats['released']);

        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->discountPushes);
    }

    public function test_when_the_live_offer_read_fails_nothing_is_discounted_but_take_offs_still_run(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->service()->run();
        $this->w->sku('C', 100);
        $this->w->sold = ['A' => 1];
        $this->w->offersFail = true;
        $this->w->discountPushes = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['removed']);                 // A sold: its discount comes off (remembered regular price)
        $this->assertSame([['A', 100.0]], $this->w->removals);
        $this->assertSame([], $this->w->discountPushes);
        $this->assertSame(1, $stats['deferred']);                // C waits
        $this->assertStringContainsString('live offer read failed', (string) $stats['additions_blocked']);
    }

    public function test_stale_order_data_blocks_new_discounts(): void
    {
        $this->w->sku('A', 100);
        $this->w->orderAge = 80.0;

        $stats = $this->service()->run();

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->discountPushes);
        $this->assertStringContainsString('80', (string) $stats['additions_blocked']);
    }

    public function test_a_removals_only_run_never_adds_a_discount(): void
    {
        $this->w->sku('A', 100);

        $stats = $this->service()->run(false, true);

        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->w->discountPushes);
    }

    public function test_skus_that_cannot_be_discounted_are_skipped_with_a_reason(): void
    {
        $this->w->sku('BELOW', 100, ['lp' => 70.0, 'ship' => 10.0])        // 95 x 0.8 = 76 < 80
            ->sku('NOLP', 100, ['lp' => 0.0])
            ->sku('NOSTOCK', 100, ['quantity' => 0])
            ->sku('INACTIVE', 100, ['active' => false])
            ->sku('NOOFFER', 100, ['noOffer' => true])
            ->sku('OK', 100);

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(1, $stats['skipped_no_cost']);
        $this->assertSame(1, $stats['skipped_no_stock']);
        $this->assertSame(2, $stats['skipped_not_listed']);
        $this->assertSame(['OK'], array_column($this->w->discountPushes, 0));
    }

    public function test_changing_the_percent_re_prices_from_the_live_regular_price(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->discountPushes = [];

        $stats = $this->service(['pct' => 10])->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(['A', 100.0, 90.0], array_slice($this->w->discountPushes[0], 0, 3));
    }

    public function test_a_discount_that_is_about_to_end_is_extended_while_the_sku_stays_zero_sold(): void
    {
        $this->w->sku('A', 100);
        $this->service()->run();
        $this->w->promos['A']['end'] = time() + 3600 * 10;       // less than the renew window left
        $this->w->discountPushes = [];

        $stats = $this->service()->run();

        $this->assertSame(1, $stats['updated']);
        $this->assertCount(1, $this->w->discountPushes);
        $this->assertGreaterThan(time() + 2 * 86400, $this->w->discountPushes[0][3]);
    }

    public function test_selected_scope_discounts_only_those_and_takes_the_rest_off(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service()->run();
        $this->assertCount(3, $this->w->promos);

        $stats = $this->service(['selected' => ['b']])->run();

        $this->assertSame(2, $stats['removed']);
        $this->assertSame(['B'], array_keys($this->w->promos));
    }

    public function test_a_rejected_price_file_is_not_remembered_and_waits_before_the_next_try(): void
    {
        $this->w->sku('A', 100)->sku('B', 100);
        $this->w->failing = ['A'];

        $stats = $this->service()->run();

        $this->assertSame('partial', $stats['status']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(['B'], array_keys($this->w->promos));

        $this->w->failing = [];
        $this->w->discountPushes = [];
        $stats = $this->service()->run();
        $this->assertSame(1, $stats['skipped_cooldown']);
        $this->assertSame([], $this->w->discountPushes);
    }

    public function test_a_rejected_take_off_keeps_the_sku_remembered_so_it_is_retried(): void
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

    public function test_the_per_run_cap_sends_take_offs_first_and_defers_the_rest(): void
    {
        $this->w->sku('A', 100)->sku('B', 100)->sku('C', 100);
        $this->service(['selected' => ['A']])->run();
        $this->w->sold = ['A' => 1];
        $this->w->discountPushes = [];

        $stats = $this->service()->run(false, false, 1);

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(2, $stats['deferred']);
    }

    public function test_a_discount_on_a_sku_that_left_product_master_is_forgotten_without_a_price_file(): void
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

    public function test_the_same_rules_work_for_macys(): void
    {
        $this->w->sku('A', 100);
        $svc = $this->service([], 'macys');

        $stats = $svc->run();

        $this->assertSame('macys', $stats['channel']);
        $this->assertSame("Macy's", $svc->label());
        $this->assertSame(1, $stats['enrolled']);
    }

    public function test_settings_helpers_clamp_and_normalise(): void
    {
        $this->assertSame(80, Mz::clampPct(500));
        $this->assertSame(1, Mz::clampPct(0));
        $this->assertSame('A B', Mz::key("  a\u{00a0}b "));
        $this->assertTrue(Mz::known('bestbuy'));
        $this->assertTrue(Mz::known('macys'));
        $this->assertFalse(Mz::known('amazon'));
        $this->assertSame('macys_zero_sold_automation', Mz::rowName('macys'));
    }
}

/** In-memory Mirakl shop: Product Master rows, live offers, running promotions, and what the automation sent. */
class FakeMiraklWorld
{
    /** @var array<string, array<string, mixed>> */
    public array $skus = [];

    /** @var array<string, array<string, mixed>> */
    public array $offers = [];

    /** @var array<string, array<string, mixed>> */
    public array $promos = [];

    /** @var array<string, int> */
    public array $sold = [];

    public ?float $orderAge = 2.0;

    public bool $offersFail = false;

    /** @var list<string> */
    public array $failing = [];

    /** @var list<array<int, mixed>> */
    public array $discountPushes = [];

    /** @var list<array<int, mixed>> */
    public array $removals = [];

    /** @var list<string> */
    public array $forgotten = [];

    /** @var list<array{0: int, 1: int}> */
    public array $history = [];

    /** @var array<string, int> */
    public array $cooldown = [];

    /** @param  array<string, mixed>  $o */
    public function sku(string $sku, float $price, array $o = []): self
    {
        $this->skus[$sku] = ['inv' => $o['inv'] ?? 10, 'lp' => $o['lp'] ?? 20.0, 'ship' => $o['ship'] ?? 5.0];
        if (! empty($o['sold'])) {
            $this->sold[$sku] = (int) $o['sold'];
        }
        if (empty($o['noOffer'])) {
            $disc = $o['discount'] ?? null;
            $this->offers[$sku] = [
                'shop_sku' => $sku, 'active' => $o['active'] ?? true, 'price' => $disc ?? $price, 'regular' => $price,
                'discount' => $disc, 'disc_start' => null, 'disc_end' => $o['disc_end'] ?? null, 'quantity' => $o['quantity'] ?? 10,
            ];
        }

        return $this;
    }
}
