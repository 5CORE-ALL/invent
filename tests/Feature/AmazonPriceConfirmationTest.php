<?php

namespace Tests\Feature;

use App\Models\AmazonDatasheet;
use App\Models\AmazonDataView;
use App\Services\AmazonPushedPricePullService;
use App\Services\AmazonSpApiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AmazonPriceConfirmationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'offer_test',
            'database.connections.offer_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Schema::create('amazon_data_view', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->json('value');
            $table->timestamps();
        });
        Schema::create('amazon_datsheets', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->string('asin')->nullable();
            $table->decimal('price');
            $table->timestamps();
        });
        Schema::create('amazon_buybox_data', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->decimal('our_listing_price')->nullable();
            $table->decimal('our_landed_price')->nullable();
            $table->decimal('our_shipping')->nullable();
            $table->decimal('buybox_listing_price')->nullable();
            $table->decimal('buybox_landed_price')->nullable();
            $table->decimal('buybox_shipping')->nullable();
            $table->boolean('is_buy_box_winner')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });
        AmazonDatasheet::create(['sku' => 'TEST', 'price' => 44.95]);
        AmazonDataView::create(['sku' => 'TEST', 'value' => ['AMAZON_PUSHED_SALE' => 39.95]]);
        \App\Models\AmazonBuyboxData::create([
            'sku' => 'TEST',
            'our_listing_price' => 44.95,
            'our_landed_price' => 44.95,
            'our_shipping' => 0,
            'buybox_listing_price' => 44.95,
            'buybox_landed_price' => 44.95,
            'buybox_shipping' => 0,
            'is_buy_box_winner' => true,
            'fetched_at' => now()->subHours(8),
        ]);
    }

    public function test_accepted_price_is_not_a_live_price_even_after_retry_limit(): void
    {
        $this->mock(AmazonSpApiService::class)->shouldReceive('getListingsItemFullDetails')
            ->with('TEST')->twice()->andReturn(['your_price' => 45, 'sale_price' => 39.95]);
        $service = app(AmazonPushedPricePullService::class);
        $this->assertSame(['price' => null, 'from_live' => false, 'wrote' => false],
            $service->confirmAfterPush('TEST', 'TEST', 39.95));
        $row = AmazonDataView::first();
        $this->assertSame('pending', $row->value['PRICE_PULL_STATUS']);
        $row->update(['value' => array_merge($row->value, [
            'PRICE_PULL_ATTEMPTS' => AmazonPushedPricePullService::MAX_ATTEMPTS - 1,
            'PRICE_PULL_DUE_AT' => now()->subMinute()->toDateTimeString(),
        ])]);
        $this->assertSame(1, $service->pullDue(1, 0)['failed']);
        $this->assertSame('failed', $row->refresh()->value['PRICE_PULL_STATUS']);
        $this->assertArrayNotHasKey('PRICE_PULLED_VALUE', $row->value);
        $this->assertSame(44.95, (float) AmazonDatasheet::first()->price);
    }

    public function test_different_live_offer_is_shown_while_waiting_for_propagation(): void
    {
        $this->mock(AmazonSpApiService::class)->shouldReceive('getListingsItemFullDetails')
            ->with('TEST')->twice()->andReturn(['customer_offer_price' => 39.96], ['customer_offer_price' => 39.95]);
        $service = app(AmazonPushedPricePullService::class);
        $this->assertSame(39.96, $service->confirmAfterPush('TEST', 'TEST', 39.95)['price']);
        $this->assertSame(39.96, (float) AmazonDatasheet::first()->price);
        $this->assertSame('pending', AmazonDataView::first()->value['PRICE_PULL_STATUS']);
        $this->travel(3)->minutes();
        $this->assertSame(1, $service->pullDue(1, 0)['pulled']);
        $this->assertSame('pulled', AmazonDataView::first()->value['PRICE_PULL_STATUS']);
        $this->assertSame(39.95, (float) AmazonDatasheet::first()->price);
        $this->assertSame(39.95, (float) \App\Models\AmazonBuyboxData::first()->our_listing_price);
    }

    public function test_manual_check_updates_only_the_observed_price_and_keeps_the_target(): void
    {
        $api = $this->mock(AmazonSpApiService::class);
        $api->shouldNotReceive('updateAmazonPriceUS');
        $api->shouldReceive('getListingsItemFullDetails')->once()->with('TEST')
            ->andReturn(['customer_offer_price' => 41.95, 'sale_price' => 39.95]);
        $service = app(AmazonPushedPricePullService::class);
        $service->scheduleAfterPush('TEST', 'TEST', 39.95);
        $this->assertSame(41.95, $service->pullSkusNow(['test'])[0]['price']);
        $data = AmazonDataView::first()->value;
        $this->assertSame(39.95, $data['AMAZON_PUSHED_SALE']);
        $this->assertSame(41.95, $data['PRICE_PULLED_VALUE']);
        $this->assertSame('pending', $data['PRICE_PULL_STATUS']);
    }
}
