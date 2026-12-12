<?php

namespace Tests\Unit;

use App\Services\Support\NewTemuoneSuggestedPriceStore;
use App\Services\TemuShopifySalesService;
use App\Support\AmazonDilGroiRule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NewTemuoneSuggestedPriceStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'temu_pricing_test',
            'database.connections.temu_pricing_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Schema::create('marketplace_percentages', function (Blueprint $table) {
            $table->string('marketplace');
            $table->decimal('percentage');
            $table->softDeletes();
        });
        DB::table('marketplace_percentages')->insert(['marketplace' => 'Temu', 'percentage' => 95]);
    }

    public function test_zero_temu_sales_do_not_override_ov_dilution_or_its_adjustments(): void
    {
        $rules = [
            AmazonDilGroiRule::make(0, 0, 65),
            AmazonDilGroiRule::make(0.1, 10, 30),
            AmazonDilGroiRule::make(10, 25, 80),
        ];
        foreach ([[0, 65], [5, 30], [10, 80], [22, 80], [100, 80]] as [$dil, $target]) {
            foreach ([true, false] as $zeroSold) {
                $this->assertSame(
                    (float) $target,
                    NewTemuoneSuggestedPriceStore::targetSgroi(100, $dil, 8, 8, $rules, null, $zeroSold)
                );
            }
        }
        // 80% slab, −10 CVR points, +5 age points.
        $this->assertSame(75.0, NewTemuoneSuggestedPriceStore::targetSgroi(100, 22, 0, 8, $rules, null, true, 5));
        $this->assertNull(NewTemuoneSuggestedPriceStore::targetSgroi(0, 22, 0, 8, $rules, null, true));
    }

    public function test_cached_minimum_is_replaced_once_without_overwriting_hand_set_or_cleared_prices(): void
    {
        Schema::create('temu_data_view', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->json('value');
            $table->timestamps();
        });
        $inputs = ['inv' => 100, 'lp' => 20, 'ship' => 0, 'margin' => 0.95, 'dil' => 22, 'temu_l30' => 0, 'cvr' => 8, 'cvr60' => 8];
        $rules = AmazonDilGroiRule::defaultsForChannel('temu');
        // Actual v11 result for the inputs above: 50% minimum instead of the 70% slab.
        $old = ['NTO_FINGERPRINT' => '4c86ad44bceaa08b6b09a3dbd3c18d7e14b42792', 'NTO_SPRICE' => 35.89, 'NTO_SGROI' => 50];
        foreach (['AUTO' => $old, 'MANUAL' => $old + ['NTO_MANUAL_SPRICE' => true], 'CLEARED' => ['NTO_CLEARED' => true]] as $sku => $value) {
            DB::table('temu_data_view')->insert(['sku' => $sku, 'value' => json_encode($value)]);
        }
        $store = new NewTemuoneSuggestedPriceStore();
        $store->loadForSkus(['AUTO', 'MANUAL', 'CLEARED']);
        $price = $store->resolve('AUTO', $inputs, $rules, null)['sprice'];
        $this->assertEqualsWithDelta(70, $this->netRoi($price, 20, 0, 0), 0.1);
        $this->assertSame(35.89, $store->resolve('MANUAL', $inputs, $rules, null)['sprice']);
        $this->assertSame(0.0, $store->resolve('CLEARED', $inputs, $rules, null)['sprice']);
        $this->assertSame(1, $store->pendingWriteCount());
        $store->flush();
        $store->loadForSkus(['AUTO']);
        $this->assertSame($price, $store->resolve('AUTO', $inputs, $rules, null)['sprice']);
        $this->assertSame(0, $store->pendingWriteCount());
    }

    public function test_sprice_and_supplier_base_must_match_to_the_cent(): void
    {
        $this->assertTrue(NewTemuoneSuggestedPriceStore::matchesSprice('47.99', '42.23'));
        $this->assertFalse(NewTemuoneSuggestedPriceStore::matchesSprice(47.99, 42.21));
        $this->assertFalse(NewTemuoneSuggestedPriceStore::matchesSprice(47.99, 42.22));
        $this->assertTrue(NewTemuoneSuggestedPriceStore::matchesSprice(34.08, 27.00));
        $this->assertTrue(NewTemuoneSuggestedPriceStore::matchesSprice(34.09, 30.00));
        $this->assertFalse(NewTemuoneSuggestedPriceStore::matchesSprice(null, 42.23));
        $this->assertFalse(NewTemuoneSuggestedPriceStore::wasSkippedAtBase(['NTO_SKIPPED_BASE' => 42.22], 42.23));
    }

    // Check the actual Temu 1 payout from the pushed cents, not the old /temu-decrease price formula.
    private function netRoi(float $sprice, float $lp, float $ship, float $ads): float
    {
        $base = TemuShopifySalesService::newTemuoneSBasePrice($sprice);
        $recovery = TemuShopifySalesService::newTemuoneRecoveryFromBase($base);

        return ($recovery * 0.95 - $ship - $lp - $sprice * $ads / 100) / $lp * 100;
    }

    public function test_snroi_target_with_ads_is_below_sgroi_at_the_saved_sprice(): void
    {
        $lp = 9.22;
        $ship = 7.2;
        $ads = 5.0;
        $grossOnly = NewTemuoneSuggestedPriceStore::priceFromExactSgroi($lp, $ship, 40.0, 0.0);
        $sprice = NewTemuoneSuggestedPriceStore::priceFromExactSgroi($lp, $ship, 40.0, $ads);

        $this->assertGreaterThan($grossOnly, $sprice);

        $snroi = $this->netRoi($sprice, $lp, $ship, $ads);
        $this->assertEqualsWithDelta(40.0, $snroi, 0.6);

        $sgroi = TemuShopifySalesService::newTemuoneSgroiAtSprice($sprice, $lp, $ship);
        $this->assertNotNull($sgroi);
        $this->assertGreaterThan($snroi, $sgroi);
    }

    public function test_dil_snroi_target_survives_temu_299_band(): void
    {
        $lp = 9.90;
        $ship = 10.04;
        $ads = 3.3;
        $sprice = NewTemuoneSuggestedPriceStore::priceFromExactSgroi($lp, $ship, 40.0, $ads);
        $this->assertGreaterThan(26.99, $sprice);

        $snroi = $this->netRoi($sprice, $lp, $ship, $ads);
        $this->assertEqualsWithDelta(40.0, $snroi, 1.0);

        $sgroi = TemuShopifySalesService::newTemuoneSgroiAtSprice($sprice, $lp, $ship);
        $this->assertNotNull($sgroi);
        $this->assertGreaterThan($snroi, $sgroi);
    }

    public function test_sprice_rejects_the_299_gap_and_uses_the_full_temu_price(): void
    {
        // Temu Price $4.62 = (base × 1.1364) + $2.99. $1.63 is that price with the $2.99 removed.
        $this->assertSame(0.0, TemuShopifySalesService::computeBaseFromFullTemuPrice(1.63));

        $base = TemuShopifySalesService::computeBaseFromFullTemuPrice(4.62);
        $this->assertEqualsWithDelta(1.434354, $base, 0.001);
        $this->assertEqualsWithDelta(4.62, TemuShopifySalesService::computeFullTemuPrice($base), 0.02);

        $sprice = NewTemuoneSuggestedPriceStore::priceFromExactSgroi(1.5, 2.0, 40.0, 2.2);
        $this->assertGreaterThan(4.0, $sprice);

        $snroi = $this->netRoi($sprice, 1.5, 2.0, 2.2);
        $this->assertEqualsWithDelta(40.0, $snroi, 1.0);

        $rebuilt = TemuShopifySalesService::computeFullTemuPrice(
            TemuShopifySalesService::computeBaseFromFullTemuPrice($sprice)
        );
        $this->assertEqualsWithDelta($sprice, $rebuilt, 0.02);
    }

    public function test_zero_ads_snroi_matches_sgroi_at_solved_price(): void
    {
        $sprice = NewTemuoneSuggestedPriceStore::priceFromExactSgroi(9.22, 7.2, 40.0, 0.0);
        $this->assertGreaterThan(0, $sprice);

        $sgroi = TemuShopifySalesService::newTemuoneSgroiAtSprice($sprice, 9.22, 7.2);
        $snroi = $this->netRoi($sprice, 9.22, 7.2, 0.0);
        $this->assertNotNull($sgroi);
        $this->assertEqualsWithDelta(40.0, $sgroi, 0.6);
        $this->assertEqualsWithDelta($sgroi, $snroi, 0.05);
    }

    public function test_write_exact_sprice_queues_persist(): void
    {
        $store = new NewTemuoneSuggestedPriceStore();
        $this->assertSame(0, $store->pendingWriteCount());
        $store->writeExactSprice('SKU-1', 19.99, 9.22, 7.2, 24.50, ['EB']);
        $this->assertSame(1, $store->pendingWriteCount());
    }

    public function test_s_r_prc_is_sprice_times_088(): void
    {
        $this->assertSame(0.0, TemuShopifySalesService::newTemuoneSRPrice(0.0));
        $this->assertEqualsWithDelta(88.0, TemuShopifySalesService::newTemuoneSRPrice(100.0), 0.001);
        $this->assertEqualsWithDelta(19.09, TemuShopifySalesService::newTemuoneSRPrice(21.69), 0.001);
    }

    public function test_s_base_prc_is_s_r_and_drops_299_under_30(): void
    {
        // S R 88.00 (>= $30): S Base = S R.
        $this->assertEqualsWithDelta(88.0, TemuShopifySalesService::newTemuoneSBasePrice(100.0), 0.001);
        // S R 19.09 (< $30): S Base = S R - 2.99.
        $this->assertEqualsWithDelta(16.10, TemuShopifySalesService::newTemuoneSBasePrice(21.69), 0.001);
        // Boundary: S R exactly $30.00 keeps S R, just under drops $2.99.
        $this->assertEqualsWithDelta(30.0, TemuShopifySalesService::newTemuoneSBasePrice(30.0 / 0.88), 0.011);
        $this->assertEqualsWithDelta(26.99, TemuShopifySalesService::newTemuoneSBasePrice(29.99 / 0.88), 0.011);
        // S R at or below $2.99 would give no base.
        $this->assertSame(0.0, TemuShopifySalesService::newTemuoneSBasePrice(3.0));
    }

    public function test_lmp_as_sprice_follows_the_same_rule(): void
    {
        $lmp = 45.50;
        $this->assertEqualsWithDelta(40.04, TemuShopifySalesService::newTemuoneSRPrice($lmp), 0.001);
        $this->assertEqualsWithDelta(40.04, TemuShopifySalesService::newTemuoneSBasePrice($lmp), 0.001);
        $lmpLow = 30.0;
        $this->assertEqualsWithDelta(26.4, TemuShopifySalesService::newTemuoneSRPrice($lmpLow), 0.001);
        $this->assertEqualsWithDelta(23.41, TemuShopifySalesService::newTemuoneSBasePrice($lmpLow), 0.001);
    }

    public function test_sprc_dil_auto_push_command_is_registered(): void
    {
        $this->assertArrayHasKey('newtemuone:sprc-dil-auto-push', Artisan::all());
    }
}
