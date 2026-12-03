<?php

namespace Tests\Unit;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The S Bid follows inputs that change around the clock (eBay price -> GPFT %, Std Price, inventory), so the
 * "C Bid differs from S Bid" sweeps must also run outside 09:00-20:00 IST. They used to be wrapped in $ist(), which left
 * a changed S Bid unpushed from 20:00 until 09:00.
 */
class EbayBidSweepScheduleTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<string> */
    private static function sweepNames(): array
    {
        return ['ebay1-dil-sbid-onchange', 'ebay2-dil-sbid-onchange', 'ebay-pmt-rule-onchange'];
    }

    public function test_bid_mismatch_sweeps_are_scheduled(): void
    {
        $names = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->description)->all();

        foreach (self::sweepNames() as $name) {
            $this->assertContains($name, $names, $name.' is not scheduled');
        }
    }

    public function test_bid_mismatch_sweeps_pass_their_filters_at_night_ist(): void
    {
        foreach (['2026-12-04 03:00:00', '2026-12-04 22:30:00', '2026-12-04 12:00:00'] as $istTime) {
            Carbon::setTestNow(Carbon::parse($istTime, 'Asia/Kolkata'));

            foreach (collect(app(Schedule::class)->events())->filter(fn ($e) => in_array((string) $e->description, self::sweepNames(), true)) as $event) {
                $this->assertTrue(
                    $event->filtersPass($this->app),
                    $event->description.' must not be blocked by a time-of-day filter at '.$istTime.' IST'
                );
            }
        }
    }
}
