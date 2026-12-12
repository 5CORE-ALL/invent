<?php

namespace Tests\Feature;

use App\Models\NeweggDataView;
use App\Support\StdPrcVsDilPricer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NeweggSuggestAmazonPriceTest extends TestCase
{
    public function test_suggestion_copies_current_amazon_cents_without_pushing_or_clearing_skipped_skus(): void
    {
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
            $table->string('sku');
            $table->json('Values');
            $table->softDeletes();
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
            DB::table('product_master')->insert(['sku' => $sku, 'Values' => '{"lp":10,"ship":2}']);
            NeweggDataView::create(['sku' => $sku, 'value' => ['SPRICE' => 35, 'NR' => 'REQ', 'SPRICE_ERROR' => 'old error']]);
        }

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
