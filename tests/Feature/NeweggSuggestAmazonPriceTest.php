<?php

namespace Tests\Feature;

use App\Models\NeweggDataView;
use App\Services\NeweggApiService;
use App\Support\StdPrcVsDilPricer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NeweggSuggestAmazonPriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        Http::fake();
        // Isolate the process-wide clearance cache from other database fixtures.
        $cache = new \ReflectionProperty(StdPrcVsDilPricer::class, 'clearanceKeys');
        $previous = $cache->getValue();
        $this->beforeApplicationDestroyed(fn () => $cache->setValue(null, $previous));
        $cache->setValue(null, null);
        config(['database.default' => 'ne_test', 'database.connections.ne_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        Schema::create('newegg_data_views', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->json('value');
            $table->timestamps();
        });
        Schema::create('product_master', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->json('Values');
            $table->softDeletes();
        });
        Schema::create('newegg_pricing', function (Blueprint $table) {
            $table->string('seller_part_number');
            $table->decimal('selling_price');
            foreach (['newegg_item_number', 'map', 'available_quantity', 'currency', 'active', 'msrp'] as $name) {
                $table->string($name)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('newegg_items', function (Blueprint $table) {
            $table->string('seller_part_number');
        });
        Schema::create('amazon_datsheets', function (Blueprint $table) {
            $table->string('sku');
            $table->decimal('price');
            $table->timestamps();
        });
        Schema::create('marketplace_percentages', function (Blueprint $table) {
            $table->string('marketplace');
            $table->softDeletes();
        });
        Schema::create('inv_days_clearances', function (Blueprint $table) {
            $table->string('sku');
            $table->string('sku_key');
            $table->string('value');
        });
        DB::table('inv_days_clearances')->insert(['sku' => 'CLEAR', 'sku_key' => 'clear', 'value' => 'YES']);
        DB::table('amazon_datsheets')->insert([
            ['sku' => 'COPY', 'price' => 24.37, 'updated_at' => '2026-02-02'],
            ['sku' => 'COPY', 'price' => 29.99, 'updated_at' => '2026-02-01'],
            ['sku' => 'CHANGED', 'price' => 20, 'updated_at' => '2026-02-02'],
            ['sku' => 'CLEAR', 'price' => 12, 'updated_at' => '2026-02-02'],
            ['sku' => 'UNSELECTED', 'price' => 18, 'updated_at' => '2026-02-02'],
        ]);
        foreach (['COPY', 'CHANGED', 'MISSING', 'CLEAR', 'UNSELECTED'] as $sku) {
            if ($sku !== 'MISSING') {
                DB::table('newegg_pricing')->insert(['seller_part_number' => $sku, 'selling_price' => 18]);
            }
            DB::table('product_master')->insert(['sku' => $sku, 'Values' => '{"lp":10,"ship":2}']);
            NeweggDataView::create(['sku' => $sku, 'value' => ['SPRICE' => 35, 'NR' => 'REQ', 'SPRICE_ERROR' => 'old error']]);
        }
    }

    public function test_only_verified_increases_skip_amazon_and_other_modes_restore_the_floor(): void
    {
        $this->postJson('/newegg-pricing-save-sprice-bulk', [
            'increase' => true,
            'updates' => [
                ['sku' => 'COPY', 'from_price' => 18, 'sprice' => 19.80],
                ['sku' => 'CHANGED', 'from_price' => 18, 'sprice' => 26.99],
                ['sku' => 'MISSING', 'from_price' => 18, 'sprice' => 19],
                ['sku' => 'CLEAR', 'from_price' => 18, 'sprice' => 19],
                ['sku' => 'UNSELECTED', 'from_price' => 18, 'sprice' => 17],
                ['sku' => 'UNSELECTED', 'from_price' => 17, 'sprice' => 19],
            ],
        ])->assertOk()->assertJsonPath('updated', 2)->assertJsonCount(4, 'errors')
            ->assertJsonPath('results.0.sprice', 19.8)->assertJsonPath('results.0.increase_sprice', 19.8)
            ->assertJsonPath('results.0.sroi', 38)->assertJsonPath('results.1.sprice', 26.99);
        $saved = NeweggDataView::all()->keyBy('sku');
        $this->assertTrue(NeweggDataView::isSavedIncrease($saved['COPY']->value, 19.8));
        foreach (['MISSING', 'CLEAR', 'UNSELECTED'] as $sku) {
            $this->assertSame(35, $saved[$sku]->value['SPRICE']);
        }
        $this->postJson('/newegg-pricing-save-sprice', ['sku' => 'COPY', 'sprice' => 19.8])
            ->assertOk()->assertJsonPath('sprice', 19.8);
        $this->postJson('/newegg-pricing-save-sprice-bulk', [
            'updates' => [['sku' => 'COPY', 'sprice' => 19.8]],
        ])->assertOk()->assertJsonPath('results.0.sprice', 24.37);
        $this->assertArrayNotHasKey('SPRICE_INCREASE', $saved['COPY']->fresh()->value);
        Http::assertNothingSent();
    }

    public function test_push_only_exempts_the_exact_saved_increase(): void
    {
        $this->postJson('/newegg-pricing-save-sprice-bulk', [
            'increase' => true,
            'updates' => [['sku' => 'COPY', 'from_price' => 18, 'sprice' => 19.8]],
        ])->assertOk()->assertJsonPath('updated', 1);

        $api = $this->mock(NeweggApiService::class);
        foreach ([[19.8, 19.8], [19.81, 24.37]] as [$requested, $expected]) {
            $api->shouldReceive('updateItemPriceBulk')->once()
                ->with([['seller_part_number' => 'COPY', 'price' => $expected, 'currency' => 'USD']], 'USA')
                ->andReturn([
                    'results' => [['seller_part_number' => 'COPY', 'success' => true, 'confirmed_price' => $expected]],
                    'blocked_by_cloudflare' => false,
                ]);
            $this->postJson('/newegg-pricing-push', ['sku' => 'COPY', 'price' => $requested, 'increase' => true])
                ->assertOk()->assertJsonPath('price', $expected);
            $this->assertSame($expected, DB::table('newegg_pricing')->where('seller_part_number', 'COPY')->value('selling_price'));
        }
        Http::assertNothingSent();
    }

    public function test_suggestion_copies_current_amazon_cents_without_pushing_or_clearing_skipped_skus(): void
    {
        $this->postJson('/newegg-pricing-save-sprice-bulk', [
            'suggest_amazon' => true,
            'updates' => [
                ['sku' => 'COPY', 'sprice' => 24.37],
                ['sku' => 'CHANGED', 'sprice' => 25],
                ['sku' => 'MISSING', 'sprice' => 0],
                ['sku' => 'CLEAR', 'sprice' => 12],
            ],
        ])->assertOk()->assertJsonPath('updated', 1)->assertJsonCount(3, 'errors')
            ->assertJsonPath('results.0.sprice', 24.37)->assertJsonPath('results.0.spft', 30.8)
            ->assertJsonPath('results.0.sroi', 75);

        $saved = NeweggDataView::all()->keyBy('sku');
        $this->assertSame(24.37, $saved['COPY']->value['SPRICE']);
        $this->assertSame('saved', $saved['COPY']->value['SPRICE_STATUS']);
        $this->assertSame('REQ', $saved['COPY']->value['NR']);
        $this->assertArrayNotHasKey('SPRICE_ERROR', $saved['COPY']->value);
        foreach (['CHANGED', 'MISSING', 'CLEAR', 'UNSELECTED'] as $sku) {
            $this->assertSame(35, $saved[$sku]->value['SPRICE']);
        }
        Http::assertNothingSent();
    }
}
