<?php

namespace Tests\Unit;

use App\Services\BestBuyPromotionService;
use App\Services\ChannelPromoPricingService;
use App\Services\ChannelSlabPromoService;
use App\Services\MacysPromotionService;
use App\Services\NeweggApiService;
use Illuminate\Support\Facades\Http;
use App\Services\NeweggPromotionService;
use App\Services\PefDilPrmtAutoApplyService;
use App\Services\SheinPromotionService;
use App\Services\ShopifyB2bPromotionService;
use App\Services\ShopifyB2cPromotionService;
use App\Services\TemuDilPrmtApplyService;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Everything is mocked: no database row is read or written and nothing is sent to any marketplace.
 */
class ChannelSlabPromoNeweggGuardTest extends TestCase
{
    /** @var array<string, MockInterface> */
    private array $m = [];

    private function service(): ChannelSlabPromoService
    {
        $this->m = [
            'rules' => Mockery::mock(PefDilPrmtAutoApplyService::class),
            'promo' => Mockery::mock(ChannelPromoPricingService::class),
            'dil' => Mockery::mock(TemuDilPrmtApplyService::class),
            'b2b' => Mockery::mock(ShopifyB2bPromotionService::class),
            'b2c' => Mockery::mock(ShopifyB2cPromotionService::class),
            'shein' => Mockery::mock(SheinPromotionService::class),
            'bestbuy' => Mockery::mock(BestBuyPromotionService::class),
            'macys' => Mockery::mock(MacysPromotionService::class),
            'newegg' => Mockery::mock(NeweggPromotionService::class),
        ];
        $this->m['rules']->shouldReceive('loadRules')->andReturn([]);
        $this->m['rules']->shouldReceive('prmtForDil')->andReturn(10.0);
        $this->m['dil']->shouldReceive('skuRows')->andReturn([['sku' => 'SKU A', 'inv' => 5, 'dil' => 12.0]]);
        $this->m['promo']->shouldReceive('mapForSkus')->andReturn([]);
        $this->m['promo']->shouldReceive('upsert')->andReturn([]);

        return new ChannelSlabPromoService(
            $this->m['rules'], $this->m['promo'], $this->m['dil'], $this->m['b2b'], $this->m['b2c'],
            $this->m['shein'], $this->m['bestbuy'], $this->m['macys'], $this->m['newegg'],
        );
    }

    public function test_newegg_live_push_is_blocked_but_prmt_is_still_saved(): void
    {
        Log::spy();
        $svc = $this->service();
        $this->m['newegg']->shouldNotReceive('apply');
        $this->m['newegg']->shouldNotReceive('remove');
        $this->m['newegg']->shouldNotReceive('cleanupEnded');
        $this->m['newegg']->shouldNotReceive('active');

        $stats = $svc->run('newegg', false, true);

        $this->assertTrue($stats['blocked']);
        $this->assertSame(0, $stats['applied']);
        $this->assertSame(0, $stats['apply']);
        $this->assertSame(1, $stats['prmt_saved'], 'the slab PRMT% is still saved');
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => $msg === 'Newegg promotion submission blocked')->atLeast()->once();
    }

    public function test_save_and_apply_on_newegg_saves_prmt_and_sends_no_request_to_newegg(): void
    {
        Http::fake();
        Log::spy();
        $this->service();
        // Real Newegg services (no mocks) so that any API call would really go through Http.
        $svc = new ChannelSlabPromoService(
            $this->m['rules'], $this->m['promo'], $this->m['dil'], $this->m['b2b'], $this->m['b2c'],
            $this->m['shein'], $this->m['bestbuy'], $this->m['macys'], new NeweggPromotionService(new NeweggApiService()),
        );

        // exactly what Save & Apply starts: promo:slab-apply newegg (no --push) and, with --push, the same result
        foreach ([false, true] as $push) {
            $stats = $svc->run('newegg', false, $push);
            $this->assertSame(1, $stats['prmt_saved'], 'PRMT% saved (push='.var_export($push, true).')');
            $this->assertSame(0, $stats['applied']);
            $this->assertSame(0, $stats['removed']);
        }

        Http::assertNothingSent();
    }

    public function test_a_queued_job_and_its_retries_cannot_submit_newegg_promotions(): void
    {
        Http::fake();
        Log::spy();
        config(['newegg_promotion.submissions_enabled' => true, 'newegg_promotion.acknowledgement' => \App\Support\NeweggPromoGuard::REQUIRED_ACK]);

        // config/queue.php hard-codes the database queue; force sync so the test never writes to the jobs table.
        config(['queue.default' => 'sync']);
        $this->assertSame('sync', config('queue.default'));
        NeweggPromoQueueProbeJob::$results = [];
        // QUEUE_CONNECTION=sync: the job runs when dispatched, and the guard is evaluated inside handle(), at execution time.
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            dispatch(new NeweggPromoQueueProbeJob());
        }
        $results = NeweggPromoQueueProbeJob::$results;

        $this->assertCount(6, $results);
        foreach ($results as $r) {
            $this->assertTrue($r['blocked']);
            $this->assertFalse($r['success']);
        }
        Http::assertNothingSent();
    }

    public function test_the_ui_says_no_promotion_is_submitted(): void
    {
        $blade = file_get_contents(base_path('resources/views/market-places/promotions.blade.php'));
        $this->assertStringContainsString('Newegg promotions are not supported through Newegg', $blade);
        $this->assertStringContainsString('Nothing is sent to Newegg.', $blade);
        $this->assertStringContainsString('NO promotion is submitted to Newegg', $blade);
        $this->assertStringContainsString('Unsupported (API)', $blade);

        $controller = file_get_contents(base_path('app/Http/Controllers/MarketPlace/PromotionsController.php'));
        $this->assertStringContainsString('NO promotion is submitted to Newegg', $controller);
    }

    public function test_newegg_dry_run_still_plans_and_deletes_nothing(): void
    {
        $svc = $this->service();
        $this->m['newegg']->shouldNotReceive('cleanupEnded');
        $this->m['newegg']->shouldNotReceive('apply');
        $this->m['newegg']->shouldNotReceive('remove');
        $this->m['newegg']->shouldReceive('active')->once()->andReturn([]);
        $this->m['newegg']->shouldReceive('plan')->once()->andReturn([
            ['sku' => 'SKU A', 'status' => 'skip', 'reason' => 'Below MAP (60.00)'],
        ]);

        $stats = $svc->run('newegg', true, true);

        $this->assertFalse($stats['blocked']);
        $this->assertSame(1, $stats['apply']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(['Below MAP' => 1], $stats['skip_reasons']);
        $this->assertSame(0, $stats['applied']);
    }

    public function test_other_marketplaces_still_push_normally(): void
    {
        Log::spy();
        $svc = $this->service();
        $this->m['bestbuy']->shouldReceive('cleanupEnded')->once()->andReturn(0);
        $this->m['bestbuy']->shouldReceive('active')->once()->andReturn([]);
        $this->m['bestbuy']->shouldReceive('apply')->once()->andReturn(['applied' => 1, 'failed' => 0, 'results' => []]);
        $this->m['newegg']->shouldNotReceive('apply');

        // limit => 1 keeps the run from writing the real progress file
        $stats = $svc->run('bestbuy', false, true, 1);

        $this->assertFalse($stats['blocked']);
        $this->assertSame(1, $stats['applied']);
    }

    public function test_live_push_allowed_only_blocks_newegg(): void
    {
        $this->assertFalse(ChannelSlabPromoService::livePushAllowed('newegg'));
        foreach (['shopify_b2b', 'shopify_b2c', 'shein', 'bestbuy', 'macys', 'tiktok', 'tiktok2'] as $channel) {
            $this->assertTrue(ChannelSlabPromoService::livePushAllowed($channel), $channel);
        }
        $this->assertFalse(ChannelSlabPromoService::livePushAllowed('ebay1'));
        $this->assertTrue(ChannelSlabPromoService::pushes('newegg'), 'pushes() itself is unchanged');
    }
}

/** Test-only job that tries to submit Newegg promotions the way a queue worker (or its retry) would. */
class NeweggPromoQueueProbeJob implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Bus\Queueable;
    use \Illuminate\Foundation\Bus\Dispatchable;
    use \Illuminate\Queue\InteractsWithQueue;

    /** @var list<array<string, mixed>> */
    public static array $results = [];

    public function handle(): void
    {
        $api = new NeweggApiService();
        self::$results[] = (new NeweggPromotionService($api))->apply(['SKU A'], 10.0, null, false, 'slab', 'slab');
        self::$results[] = $api->submitItemPromotionsAndWait([['seller_part_number' => 'X', 'promo_price' => 9, 'start_date' => '2026-12-02', 'end_date' => '2026-12-14']]);
    }
}
