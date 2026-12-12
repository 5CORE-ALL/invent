<?php

namespace Tests\Feature;

use App\Models\FaireDataView;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FairePriceBatchTest extends TestCase
{
    private const URL = '/faire/pricing-save-sprice';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutMiddleware();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('faire_data_views', function (Blueprint $table) {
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
        Schema::create('marketplace_percentages', function (Blueprint $table) {
            $table->string('marketplace');
            $table->integer('percentage');
            $table->softDeletes();
        });
        DB::table('marketplace_percentages')->insert(['marketplace' => 'Faire', 'percentage' => 80]);
        DB::table('product_master')->insert(['sku' => 'FA  1', 'Values' => '{"lp":4}']);
        FaireDataView::create(['sku' => "FA\u{00A0}1", 'value' => [
            'SPRICE' => 15, 'sprice' => 14, 'PUSH_STATUS' => 'pushed', 'SPRICE_MANUAL' => true,
        ]]);
    }

    public function test_large_discount_batch_saves_every_sku_and_reads_costs_once(): void
    {
        $updates = [];
        for ($i = 1; $i <= 1200; $i++) {
            $updates[] = ['sku' => "FA $i", 'sprice' => (999 + $i) / 100];
        }
        DB::enableQueryLog();
        $this->postJson(self::URL, ['expected_count' => 1200, 'updates' => $updates])
            ->assertOk()->assertExactJson(['success' => true, 'updated' => 1200]);
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'product_master')));
        $saved = FaireDataView::orderBy('id')->get();
        $this->assertCount(1200, $saved);
        $this->assertEquals(array_column($updates, 'sprice'), $saved->pluck('value.SPRICE')->all());
        $first = $saved->first()->value;
        $this->assertSame(10, $first['sprice']);
        $this->assertSame(40, $first['SGPFT']);
        $this->assertSame(100, $first['SROI']);
        $this->assertTrue($first['SPRICE_MANUAL']);
        $this->assertArrayNotHasKey('PUSH_STATUS', $first);
    }

    public function test_incomplete_batch_never_changes_existing_prices(): void
    {
        $one = ['sku' => 'FA 1', 'sprice' => 10];
        foreach ([[$one], [$one, ['sku' => 'FA 2']], [$one, ['sku' => 'FA 2', 'sprice' => 'bad']], [$one, $one]] as $updates) {
            $this->postJson(self::URL, ['expected_count' => 2, 'updates' => $updates])->assertStatus(422);
        }
        $this->assertSame(15, FaireDataView::sole()->value['SPRICE']);
    }

    public function test_write_failure_rolls_back_earlier_rows(): void
    {
        DB::statement("CREATE TRIGGER fail_insert BEFORE INSERT ON faire_data_views BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->postJson(self::URL, ['updates' => [
            ['sku' => 'FA 1', 'sprice' => 12],
            ['sku' => 'FA 2', 'sprice' => 11],
        ]])->assertStatus(500);
        $this->assertSame(15, FaireDataView::sole()->value['SPRICE']);
    }

    public function test_status_only_and_explicit_clear_still_work(): void
    {
        $this->post(self::URL, ['sku' => 'FA 1', 'push_status' => 'error'])->assertOk();
        $this->assertSame('error', FaireDataView::sole()->value['PUSH_STATUS']);
        $this->assertSame(15, FaireDataView::sole()->value['SPRICE']);
        $this->postJson(self::URL, ['updates' => [['sku' => 'FA 1', 'sprice' => 0]]])->assertOk();
        $stored = FaireDataView::sole()->value;
        $this->assertSame(0, $stored['SPRICE']);
        $this->assertSame(0, $stored['sprice']);
        $this->assertArrayNotHasKey('PUSH_STATUS', $stored);
    }
}
