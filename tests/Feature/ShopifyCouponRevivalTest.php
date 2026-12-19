<?php

namespace Tests\Feature;

use App\Models\ShopifyCoupon;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use Illuminate\Support\Facades\DB;

/**
 * Deactivation / revival of a coupon whose products all sold, against the stateful FAKE Shopify (never a real store):
 * the original end date is recorded before the deactivation request, restored exactly, the coupon is re-read after
 * activation, a coupon a person switched off (or that simply expired) is never switched on by the job, and a failed
 * activation leaves a safe, reported state.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponRevivalTest.php
 */
class ShopifyCouponRevivalTest extends ShopifyCouponTestCase
{
    private const A = 'shopify_b2c';

    private function auto(): ShopifyCouponAutomation
    {
        return app(ShopifyCouponAutomation::class);
    }

    private function tick(): array
    {
        return $this->auto()->run(self::A, ['execute' => true]);
    }

    private function remote(string $code = 'SAVE05OFF'): array
    {
        foreach ($this->shopify->discounts($this->host(self::A)) as $id => $d) {
            if ($d['code'] === $code) {
                return $d + ['id' => $id];
            }
        }

        return [];
    }

    private function coupon(): ShopifyCoupon
    {
        return ShopifyCoupon::query()->firstOrFail()->refresh();
    }

    /** A coupon with one product, automation on; $derive = Shopify-like status derived from start/end dates. */
    private function setUpCoupon(bool $derive, array $skus = ['CS 04 2W']): string
    {
        $this->shopify->set($this->host(self::A), 'derive_status', $derive);
        $this->assertTrue($this->make(self::A, 'SAVE05OFF', $skus)['ok']);
        $this->auto()->setEnabled(self::A, true, 'tester');

        return (string) $this->remote()['endsAt'];
    }

    private function sellOut(): void
    {
        $this->sell(self::A, 'CS 04 2W', 1);
    }

    private function sellAgeOut(): void
    {
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
    }

    /** @return list<string> */
    private function ops(): array
    {
        return array_column($this->shopify->requests, 'op');
    }

    public function test_the_original_end_date_is_saved_locally_BEFORE_the_deactivation_request_is_sent(): void
    {
        $original = $this->setUpCoupon(false);
        $seen = ['at_request' => 'never sent'];
        $this->shopify->beforeMutation = function (string $op) use (&$seen) {
            if ($op === 'discountCodeDeactivate') {
                $c = ShopifyCoupon::query()->first();
                $seen = ['at_request' => $c->auto_deactivated_ends_at?->toDateTimeString(), 'when' => $c->auto_deactivated_at?->toDateTimeString()];
            }
        };
        $this->sellOut();

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertNotNull($seen['at_request'], 'the original end date must already be stored when Shopify gets the deactivation');
        $this->assertNotNull($seen['when']);
        $this->assertSame(gmdate('Y-m-d H:i:s', strtotime($original)), \Illuminate\Support\Carbon::parse($seen['at_request'], config('app.timezone'))->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('EXPIRED', $this->remote()['status']);
    }

    public function test_a_deactivation_shopify_definitely_refused_withdraws_the_marker_and_one_with_an_unknown_outcome_heals_on_the_next_run(): void
    {
        $this->setUpCoupon(false);
        $this->sellOut();
        $this->shopify->set($this->host(self::A), 'deny_mutation', true);
        $r = $this->tick();
        $this->assertFalse($r['ok']);
        $this->assertNull($this->coupon()->auto_deactivated_at, 'a refused deactivation leaves no "we switched it off" marker behind');
        $this->assertSame('ACTIVE', $this->remote()['status']);
        $this->shopify->set($this->host(self::A), 'deny_mutation', false);

        // outcome unknown: the request times out, the marker stays...
        $this->shopify->set($this->host(self::A), 'timeout_on_mutation', true);
        $r = $this->tick();
        $this->assertFalse($r['ok']);
        $this->assertNotNull($this->coupon()->auto_deactivated_at);
        $this->assertSame('ACTIVE', $this->remote()['status'], 'it never applied');

        // ...and when the sale ages out the next run finds the coupon active and clears the stale marker
        $this->shopify->set($this->host(self::A), 'timeout_on_mutation', false);
        $this->sellAgeOut();
        $n = count($this->shopify->mutations());
        $r = $this->tick();
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations(), 'nothing to change on Shopify');
        $this->assertNull($this->coupon()->auto_deactivated_at, 'the stale marker is cleared');
        $this->assertNull($this->coupon()->auto_deactivated_ends_at);
    }

    public function test_the_exact_original_end_date_is_restored_and_the_coupon_is_read_again_after_activation(): void
    {
        $original = $this->setUpCoupon(true);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $this->assertNotSame($original, $this->remote()['endsAt'], 'Shopify overwrote the end date with "now"');

        $this->sellAgeOut();
        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['SAVE05OFF'], $r['summary']['reactivated']);
        $this->assertSame($original, $this->remote()['endsAt'], 'the original end date, to the second');
        $this->assertSame('ACTIVE', $this->remote()['status']);
        $this->assertSame('ACTIVE', $this->coupon()->shopify_status, 'local status comes from the re-read, not from the request');
        $this->assertSame('verified', $this->coupon()->sync_status);
        $this->assertNull($this->coupon()->auto_deactivated_at);
        $ops = $this->ops();
        $lastWrite = max(array_keys(array_filter($ops, fn ($o) => in_array($o, FakeShopifyCoupons::MUTATIONS, true))));
        $this->assertGreaterThan($lastWrite, array_key_last($ops), 'the last thing sent to Shopify is a READ of the coupon');
    }

    public function test_a_coupon_without_an_original_end_date_is_restored_without_one(): void
    {
        $this->shopify->set($this->host(self::A), 'derive_status', true);
        $this->live();
        $this->assertTrue($this->svc()->create(self::A, ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W'], 'ends_at' => null], 'tester')['ok']);
        $this->auto()->setEnabled(self::A, true, 'tester');
        $this->assertNull($this->remote()['endsAt']);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->assertNotNull($this->remote()['endsAt']);

        $this->sellAgeOut();
        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertNull($this->remote()['endsAt'], 'no end date, as before');
        $this->assertSame('ACTIVE', $this->remote()['status']);
    }

    public function test_an_expired_coupon_is_never_switched_on_by_the_job(): void
    {
        $this->setUpCoupon(true);
        // it simply EXPIRED on Shopify (end date passed); the automation never touched it
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'endsAt', gmdate('Y-m-d\TH:i:s\Z', time() - 86400));
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $n = count($this->shopify->mutations());

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations(), 'no update, no activation');
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $this->assertSame('verified', $this->coupon()->sync_status);
    }

    public function test_a_coupon_the_job_deactivated_whose_original_end_date_has_since_passed_stays_off(): void
    {
        $this->setUpCoupon(true);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->sellAgeOut();
        // time passes: the original end date is now in the past
        $this->coupon()->update(['auto_deactivated_ends_at' => now()->subDay()]);
        $n = count($this->shopify->mutations());

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertSame('EXPIRED', $this->remote()['status']);
    }

    public function test_a_future_dated_coupon_counts_as_usable_for_removal_and_for_re_enrolment_and_stays_scheduled(): void
    {
        $this->setUpCoupon(true, ['CS 04 2W', 'CS 05 2W']);
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'startsAt', gmdate('Y-m-d\TH:i:s\Z', time() + 5 * 86400));
        $this->assertSame('SCHEDULED', $this->remote()['status']);
        $this->sellOut();

        $r = $this->tick();
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['gid://shopify/ProductVariant/1002'], array_values($this->remote()['variants']), 'the sold SKU left the scheduled coupon');
        $this->assertSame('SCHEDULED', $this->remote()['status']);

        $this->sellAgeOut();
        $r = $this->tick();
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertEqualsCanonicalizing(['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1002'], array_values($this->remote()['variants']));
        $this->assertSame('SCHEDULED', $this->remote()['status'], 'still scheduled: it is not activated early');
    }

    public function test_a_future_dated_coupon_whose_products_all_sold_is_deactivated_and_revived_to_scheduled_with_its_end_date(): void
    {
        $original = $this->setUpCoupon(true);
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'startsAt', gmdate('Y-m-d\TH:i:s\Z', time() + 5 * 86400));
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->assertSame('EXPIRED', $this->remote()['status']);

        $this->sellAgeOut();
        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('SCHEDULED', $this->remote()['status']);
        $this->assertSame($original, $this->remote()['endsAt']);
    }

    public function test_a_coupon_a_person_switched_off_is_not_revived_even_when_every_product_is_zero(): void
    {
        $this->setUpCoupon(true);
        $this->assertTrue($this->svc()->deactivate(self::A, $this->coupon()->id)['ok']);
        $n = count($this->shopify->mutations());

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertSame('EXPIRED', $this->remote()['status']);
    }

    public function test_when_a_person_re_activates_a_job_deactivated_coupon_the_marker_is_cleared_so_a_later_manual_deactivation_is_not_undone(): void
    {
        $this->setUpCoupon(true);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->assertNotNull($this->coupon()->auto_deactivated_at);

        // a person switches it back on (drops the end date); the sale has aged out meanwhile
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'endsAt', null);
        $this->assertSame('ACTIVE', $this->remote()['status']);
        $this->sellAgeOut();
        $this->tick();
        $this->assertNull($this->coupon()->auto_deactivated_at, 'it is on again: the old "the job switched it off" marker is gone');

        // the person later switches it off themselves; the sale ages out
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'endsAt', gmdate('Y-m-d\TH:i:s\Z', time() - 60));
        $n = count($this->shopify->mutations());
        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations(), 'a human decision is never reversed');
        $this->assertSame('EXPIRED', $this->remote()['status']);
    }

    public function test_an_end_date_a_person_set_after_the_job_deactivated_the_coupon_blocks_the_revival(): void
    {
        $this->setUpCoupon(false);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->shopify->setDiscount($this->host(self::A), $this->remote()['id'], 'endsAt', gmdate('Y-m-d\TH:i:s\Z', time() + 60 * 86400));   // status still EXPIRED
        $this->sellAgeOut();
        $n = count($this->shopify->mutations());

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $one = $this->svc()->syncEligibility(self::A, $this->coupon()->id, ['reenroll' => true], 'tester');
        $this->assertStringContainsString('changed after the automation deactivated it', $one['message'], 'the reason is reported');
    }

    public function test_a_failed_activation_leaves_a_safe_inactive_reported_state_and_the_next_run_completes_it(): void
    {
        $original = $this->setUpCoupon(false);   // stored status: updating the end date does not switch the coupon on, only the activation does
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->sellAgeOut();
        $this->shopify->set($this->host(self::A), 'activate_user_error', true);

        $r = $this->tick();

        $this->assertFalse($r['ok'], 'the failure is reported');
        $this->assertNotEmpty($r['summary']['failures']);
        $this->assertSame('EXPIRED', $this->remote()['status'], 'the coupon is not live');
        $c = $this->coupon();
        $this->assertNotNull($c->auto_deactivated_at, 'still recorded as switched off by the job, so the revival is retried');
        $this->assertNotEmpty($c->last_error);
        $this->assertNotContains('discountCodeDelete', $this->shopify->mutations());

        // Shopify recovers: the same job finishes the revival (its own end-date restore is not mistaken for a human edit)
        $this->shopify->set($this->host(self::A), 'activate_user_error', false);
        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('ACTIVE', $this->remote()['status']);
        $this->assertSame($original, $this->remote()['endsAt']);
        $this->assertNull($this->coupon()->auto_deactivated_at);
    }

    public function test_an_activation_shopify_acknowledges_but_does_not_apply_is_not_reported_as_done(): void
    {
        $this->setUpCoupon(false);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->sellAgeOut();
        $this->shopify->set($this->host(self::A), 'activate_noop', true);

        $r = $this->tick();

        $this->assertFalse($r['ok']);
        $this->assertSame([], $r['summary']['reactivated']);
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $this->assertNotNull($this->coupon()->auto_deactivated_at, 'retried on the next run');
        $this->assertSame('drift', $this->coupon()->sync_status);
    }

    public function test_an_activation_that_moves_the_end_date_is_corrected_back_to_the_original_and_verified(): void
    {
        $original = $this->setUpCoupon(false);
        $this->sellOut();
        $this->assertTrue($this->tick()['ok']);
        $this->sellAgeOut();
        $this->shopify->set($this->host(self::A), 'activate_moves_end', true);

        $r = $this->tick();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['SAVE05OFF'], $r['summary']['reactivated']);
        $this->assertSame($original, $this->remote()['endsAt'], 'activation moved it a year out; the job put the original back');
        $this->assertSame('ACTIVE', $this->remote()['status']);
    }

    public function test_dry_run_never_deactivates_or_revives_and_sends_no_mutation(): void
    {
        $this->setUpCoupon(true);
        $this->sellOut();
        config(['shopify_coupons.live_writes' => false]);

        $r = $this->auto()->run(self::A, ['execute' => true]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('dry_run', $r['mode']);
        $this->assertCount(1, $this->shopify->mutations(), 'only the create from setUp');
        $this->assertNull($this->coupon()->auto_deactivated_at, 'no marker written by a dry run');
        $this->assertSame('ACTIVE', $this->remote()['status']);
    }
}
