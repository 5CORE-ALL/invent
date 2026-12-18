<?php

namespace Tests\Unit;

use App\Services\AmazonMultiBuyService;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AmazonMultiBuyTest extends TestCase
{
    public function test_validate_needs_rising_percentages(): void
    {
        $this->assertNull(AmazonMultiBuyRule::validate(['buy2' => 1, 'buy3' => 2, 'buy4' => 3]));
        $this->assertStringContainsString('Buy 3', (string) AmazonMultiBuyRule::validate(['buy2' => 5, 'buy3' => 5, 'buy4' => 6]));
        $this->assertStringContainsString('Buy 2', (string) AmazonMultiBuyRule::validate(['buy2' => 0, 'buy3' => 2, 'buy4' => 3]));
        $this->assertStringContainsString('Buy 4', (string) AmazonMultiBuyRule::validate(['buy2' => 1, 'buy3' => 2, 'buy4' => 90]));
        $this->assertStringContainsString('Buy 2', (string) AmazonMultiBuyRule::validate(['buy3' => 2, 'buy4' => 3]));
    }

    public function test_plan_is_null_when_off_and_percent_levels_when_on(): void
    {
        $this->assertNull(AmazonMultiBuyRule::plan(['buy2' => 1, 'buy3' => 2, 'buy4' => 3, 'enabled' => false]));

        $plan = AmazonMultiBuyRule::plan(['buy2' => 1, 'buy3' => 2.5, 'buy4' => 3, 'enabled' => true]);
        $this->assertSame('percent', $plan[0]['schedule'][0]['discount_type']);
        $this->assertSame(
            [['lower_bound' => 2, 'value' => 1], ['lower_bound' => 3, 'value' => 2.5], ['lower_bound' => 4, 'value' => 3]],
            $plan[0]['schedule'][0]['levels']
        );
    }

    public function test_rule_is_saved_and_defaults_to_off(): void
    {
        Storage::fake('local');
        $this->assertFalse(AmazonMultiBuyRule::load()['enabled']);
        $this->assertSame(1.0, AmazonMultiBuyRule::load()['buy2']);

        AmazonMultiBuyRule::save(['buy2' => 3, 'buy3' => 6, 'buy4' => 10], true);
        $rule = AmazonMultiBuyRule::load();
        $this->assertTrue($rule['enabled']);
        $this->assertSame(6.0, $rule['buy3']);
        $this->assertNotNull(AmazonMultiBuyRule::plan());

        $this->assertFalse(AmazonMultiBuyRule::disable()['enabled']);
        $this->assertNull(AmazonMultiBuyRule::plan());
        $this->assertSame(10.0, AmazonMultiBuyRule::load()['buy4']);
    }

    public function test_with_plan_only_touches_the_all_audience_offer(): void
    {
        $offers = [
            ['audience' => 'ALL', 'marketplace_id' => 'ATVPDKIKX0DER', 'our_price' => [['schedule' => [['value_with_tax' => 20]]]]],
            ['audience' => 'B2B', 'marketplace_id' => 'ATVPDKIKX0DER', 'our_price' => [['schedule' => [['value_with_tax' => 18]]]]],
        ];
        $plan = AmazonMultiBuyRule::plan(['buy2' => 1, 'buy3' => 2, 'buy4' => 3, 'enabled' => true]);

        [$added, $changed] = AmazonMultiBuyService::withPlan($offers, $plan);
        $this->assertTrue($changed);
        $this->assertSame($plan, $added[0]['quantity_discount_plan']);
        $this->assertArrayNotHasKey('quantity_discount_plan', $added[1]);
        $this->assertSame($offers[0]['our_price'], $added[0]['our_price']);

        [, $again] = AmazonMultiBuyService::withPlan($added, $plan);
        $this->assertFalse($again, 'same plan again is a no-op');

        [$removed, $removedChanged] = AmazonMultiBuyService::withPlan($added, null);
        $this->assertTrue($removedChanged);
        $this->assertArrayNotHasKey('quantity_discount_plan', $removed[0]);

        [$none] = AmazonMultiBuyService::withPlan([$offers[1]], $plan);
        $this->assertNull($none, 'no ALL offer to attach to');
    }

    public function test_patch_failure_reads_amazon_issues(): void
    {
        $this->assertNull(AmazonMultiBuyService::failureFromPatchResponse(['status' => 'ACCEPTED', 'issues' => []], false));
        $this->assertNull(AmazonMultiBuyService::failureFromPatchResponse(['status' => 'VALID', 'issues' => [['severity' => 'WARNING', 'message' => 'meh']]], false));
        $this->assertSame('bad tier', AmazonMultiBuyService::failureFromPatchResponse(['status' => 'INVALID', 'issues' => [['severity' => 'ERROR', 'message' => 'bad tier']]], false));
        $this->assertNotNull(AmazonMultiBuyService::failureFromPatchResponse([], true));
    }
}
