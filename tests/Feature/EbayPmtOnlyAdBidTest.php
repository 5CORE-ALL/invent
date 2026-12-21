<?php

namespace Tests\Feature;

use App\Http\Controllers\Campaigns\EbayCampaignAdsController;
use App\Services\EbayPmtPushService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/** While Ads Rule PMT is on, no other rule may set a Promoted Listings ad rate. */
class EbayPmtOnlyAdBidTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        config([
            'cache.default' => 'array',
            'services.ebay.app_id' => 'test-app',
            'services.ebay.cert_id' => 'test-cert',
            'services.ebay.refresh_token' => 'test-refresh',
        ]);

        Schema::create('ebay_campaign_ads', function (Blueprint $t) {
            $t->id();
            foreach (['listing_id', 'sku', 'campaign_id', 'campaign_status', 'funding_strategy', 'promote_with_ad', 'ad_id'] as $c) {
                $t->string($c)->nullable();
            }
            $t->decimal('suggested_bid', 6, 2)->nullable();
            $t->decimal('bid_percentage', 6, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('ebay_metrics', function (Blueprint $t) {
            $t->id();
            $t->string('item_id');
            $t->string('sku');
            $t->string('listing_status')->nullable();
            foreach (['views', 'l7_views', 'ebay_l30', 'ebay_price'] as $c) {
                $t->decimal($c, 10, 2)->default(0);
            }
            $t->timestamps();
        });
        Schema::create('shopify_skus', function (Blueprint $t) {
            $t->id();
            $t->string('sku');
            $t->integer('inv')->default(0);
            $t->integer('quantity')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('ebay_sbid_rules', function (Blueprint $t) {
            $t->string('key');
            $t->text('rule');
        });

        DB::table('ebay_metrics')->insert(['item_id' => '111', 'sku' => 'SKU-1', 'listing_status' => 'ACTIVE', 'views' => 100, 'ebay_l30' => 3]);
        DB::table('ebay_campaign_ads')->insert(['listing_id' => '111', 'sku' => 'SKU-1', 'suggested_bid' => 18]);

        Http::fake([
            '*oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 7200]),
            '*/ad_campaign/*' => Http::response(['adId' => 'ad-1'], 201),
        ]);
    }

    private function enrollWithPmtDecision(?string $bid): array
    {
        $pmt = Mockery::mock(EbayPmtPushService::class);
        $pmt->shouldReceive('newAdBids')->andReturn(['111' => ['bid' => $bid, 'reason' => 'PMT reason']]);
        $this->app->instance(EbayPmtPushService::class, $pmt);

        return app(EbayCampaignAdsController::class)
            ->enrollInCampaign(new Request(['listing_ids' => ['111'], 'campaign_id' => 'c1']))
            ->getData(true);
    }

    public function test_new_ad_takes_the_pmt_bid_not_the_s_bid_rule(): void
    {
        $out = $this->enrollWithPmtDecision('8.0');

        $this->assertSame(1, $out['success'], json_encode($out));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ad_campaign/c1/ad') && (float) $r['bidPercentage'] === 8.0);
    }

    public function test_no_ad_is_created_when_pmt_gives_no_bid(): void
    {
        $out = $this->enrollWithPmtDecision(null);

        $this->assertSame(1, $out['skipped'], json_encode($out));
        $this->assertStringContainsString('PMT reason', $out['results'][0]['reason']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/ad_campaign/'));
    }
}
