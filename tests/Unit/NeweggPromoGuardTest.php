<?php

namespace Tests\Unit;

use App\Services\NeweggApiService;
use App\Services\NeweggPromotionService;
use App\Support\NeweggPromoGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class NeweggPromoGuardTest extends TestCase
{
    private function validRow(): array
    {
        return ['seller_part_number' => 'X 1', 'promo_price' => 9.5, 'start_date' => '2026-12-02', 'end_date' => '2026-12-14'];
    }

    public function test_submissions_are_off_by_default(): void
    {
        $this->assertFalse(config('newegg_promotion.submissions_enabled'));
        $this->assertFalse(NeweggPromoGuard::configAllows());
        $this->assertFalse(NeweggPromoGuard::enabled());
    }

    public function test_flag_alone_or_a_loose_value_cannot_enable_submissions(): void
    {
        foreach ([true, 'true', 1, '1', 'yes'] as $flag) {
            config(['newegg_promotion.submissions_enabled' => $flag, 'newegg_promotion.acknowledgement' => '']);
            $this->assertFalse(NeweggPromoGuard::configAllows(), 'flag '.var_export($flag, true).' without acknowledgement');
        }
        foreach (['true', 1, '1', 'yes'] as $flag) {
            config(['newegg_promotion.submissions_enabled' => $flag, 'newegg_promotion.acknowledgement' => NeweggPromoGuard::REQUIRED_ACK]);
            $this->assertFalse(NeweggPromoGuard::configAllows(), 'loose flag '.var_export($flag, true));
        }
        config(['newegg_promotion.submissions_enabled' => true, 'newegg_promotion.acknowledgement' => 'yes please']);
        $this->assertFalse(NeweggPromoGuard::configAllows());
    }

    public function test_both_settings_are_needed_in_config_and_testing_env_still_blocks(): void
    {
        config(['newegg_promotion.submissions_enabled' => true, 'newegg_promotion.acknowledgement' => NeweggPromoGuard::REQUIRED_ACK]);
        $this->assertTrue(NeweggPromoGuard::configAllows());
        $this->assertFalse(NeweggPromoGuard::enabled(), 'never enabled while APP_ENV=testing');
    }

    public function test_the_api_layer_sends_nothing_and_reports_blocked(): void
    {
        Http::fake();
        Log::spy();
        $api = new NeweggApiService();

        $res = $api->submitItemPromotions([$this->validRow()]);
        $this->assertFalse($res['success']);
        $this->assertTrue($res['blocked']);
        $this->assertArrayNotHasKey('request_id', $res);

        $wait = $api->submitItemPromotionsAndWait([$this->validRow()]);
        $this->assertFalse($wait['success']);
        $this->assertTrue($wait['blocked']);
        $this->assertSame('', $wait['request_id']);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => $msg === 'Newegg promotion submission blocked')->atLeast()->once();
    }

    public function test_the_raw_feed_sender_is_blocked_for_promotions_only(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $api = new NeweggApiService();
        $send = new ReflectionMethod($api, 'submitXmlFeed');
        $send->setAccessible(true);

        $blocked = $send->invoke($api, '<x/>', 'ITEM_PROMOTION_DATA', 'b2c');
        $this->assertTrue($blocked['blocked']);
        Http::assertNothingSent();

        // Other Newegg feeds (price, inventory...) are not affected by the guard.
        $send->invoke($api, '<x/>', 'PRICE_DATA', 'b2c');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'requesttype=PRICE_DATA'));
    }

    public function test_apply_and_remove_are_blocked_before_any_lookup_or_record(): void
    {
        $api = Mockery::mock(NeweggApiService::class);
        $api->shouldNotReceive('submitItemPromotionsAndWait');
        $api->shouldNotReceive('submitItemPromotions');
        $api->shouldNotReceive('readLiveSellingPrice');
        Log::spy();
        $svc = new NeweggPromotionService($api);

        $apply = $svc->apply(['SKU A', 'SKU B'], 10.0, null, false, 'slab', 'slab');
        $this->assertTrue($apply['blocked']);
        $this->assertFalse($apply['success']);
        $this->assertSame(0, $apply['applied']);
        $this->assertSame(['blocked', 'blocked'], array_column($apply['results'], 'status'));

        $remove = $svc->remove(['SKU A'], 'slab');
        $this->assertTrue($remove['blocked']);
        $this->assertSame(0, $remove['removed']);

        // cleanupEnded deletes promotion records, so it does nothing while disabled (and never touches the database here).
        $this->assertSame(0, $svc->cleanupEnded());

        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => $msg === 'Newegg promotion submission blocked')->atLeast()->times(2);
    }
}
