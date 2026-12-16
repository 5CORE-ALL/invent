<?php

namespace Tests\Feature;

use App\Services\EbayAds\EbayApiAdMembershipVerifier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The live eBay confirmation behind every PAUSED-row remap. HTTP is faked: nothing here calls eBay. */
class EbayApiAdMembershipVerifierTest extends TestCase
{
    private const URL = 'https://api.ebay.com/sell/marketing/v1/ad_campaign/*/ad*';

    private function verifier(?callable $token = null): EbayApiAdMembershipVerifier
    {
        return new EbayApiAdMembershipVerifier($token ?? fn () => 'TOKEN', 3, 0);
    }

    public function test_an_empty_ads_list_means_absent_and_a_listed_ad_means_present(): void
    {
        Http::fake([self::URL => Http::sequence()->push(['ads' => []])->push(['ads' => [['adId' => '1', 'adStatus' => 'ARCHIVED']]])]);

        $this->assertFalse($this->verifier()->adExists('C1', 'L1'));
        $this->assertTrue($this->verifier()->adExists('C1', 'L2'), 'for the OLD listing any ad eBay still lists counts as present');
    }

    public function test_the_request_is_a_read_only_get_with_the_listing_filter_and_a_bearer_token(): void
    {
        Http::fake([self::URL => Http::response(['ads' => []])]);

        $this->verifier()->adExists('C9', 'L9');

        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/ad_campaign/C9/ad') && str_contains($r->url(), 'listing_ids=L9') && $r->hasHeader('Authorization', 'Bearer TOKEN'));
        Http::assertSentCount(1);
    }

    public function test_for_the_new_listing_only_an_active_or_paused_ad_counts(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->push(['ads' => [['adStatus' => 'ACTIVE']]])
            ->push(['ads' => [['adStatus' => 'paused']]])
            ->push(['ads' => [['adStatus' => 'ARCHIVED']]])
            ->push(['ads' => [['adStatus' => 'ENDED'], ['adStatus' => 'ARCHIVED']]])
            ->push(['ads' => [['adId' => 'x']]])                       // no adStatus: shape changed, unknown
            ->push(['ads' => []])]);

        $v = $this->verifier();
        $this->assertTrue($v->adExists('C', 'A', true));
        $this->assertTrue($v->adExists('C', 'B', true));
        $this->assertFalse($v->adExists('C', 'D', true), 'an archived ad is not a membership');
        $this->assertFalse($v->adExists('C', 'E', true));
        $this->assertNull($v->adExists('C', 'F', true), 'missing adStatus is unknown, never "present"');
        $this->assertFalse($v->adExists('C', 'G', true));
    }

    public function test_errors_are_unknown_never_absent(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->push(['errors' => [['message' => 'no such campaign']]], 404)   // 4xx: no retry, unknown
            ->push('boom', 500)->push('boom', 502)->push('boom', 503)        // 5xx x3: unknown
            ->push(['unexpected' => true])                                    // 200 without "ads": unknown
            ->push('', 401)]);

        $v = $this->verifier();
        $this->assertNull($v->adExists('C', '404'));
        $this->assertNull($v->adExists('C', '500'));
        $this->assertNull($v->adExists('C', 'shape'));
        $this->assertNull($v->adExists('C', '401'));
    }

    public function test_transient_failures_are_retried_and_then_trusted(): void
    {
        Http::fake([self::URL => Http::sequence()->push('slow down', 429)->push('oops', 500)->push(['ads' => [['adStatus' => 'ACTIVE']]])]);

        $this->assertTrue($this->verifier()->adExists('C', 'L', true));
        Http::assertSentCount(3);
    }

    public function test_a_token_failure_is_unknown_and_never_calls_ebay(): void
    {
        Http::fake();

        $v = $this->verifier(function () { throw new \RuntimeException('no credentials'); });

        $this->assertNull($v->adExists('C', 'L'));
        Http::assertNothingSent();
    }

    public function test_answers_are_remembered_only_within_one_verifier_never_across_runs(): void
    {
        Http::fake([self::URL => Http::sequence()->push(['ads' => []])->push(['ads' => [['adStatus' => 'ACTIVE']]])]);

        $run1 = $this->verifier();
        $this->assertFalse($run1->adExists('C', 'L', true));
        $this->assertFalse($run1->adExists('C', 'L', true), 'asked twice in one run: one request');
        Http::assertSentCount(1);

        $run2 = $this->verifier(); // the next run starts clean: an enrollment in between is seen
        $this->assertTrue($run2->adExists('C', 'L', true));
        Http::assertSentCount(2);
    }

    public function test_ad_state_tells_live_archived_none_and_unknown_apart(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        Http::fake([self::URL => Http::sequence()
            ->push(['ads' => [['adStatus' => 'ACTIVE']]])
            ->push(['ads' => [['adStatus' => 'PAUSED']]])
            ->push(['ads' => [['adStatus' => 'ARCHIVED']]])
            ->push(['ads' => [['adStatus' => 'ENDED'], ['adStatus' => 'ARCHIVED']]])
            ->push(['ads' => []])
            ->push(['ads' => [['adId' => 'x']]])                         // no status
            ->push(['ads' => [['adStatus' => 'SOMETHING_NEW']]])         // a status this code does not know
            ->push(['ads' => [['adStatus' => 'ARCHIVED'], ['adStatus' => 'ACTIVE']]])  // one live ad is enough
            ->push('boom', 500)->push('boom', 500)->push('boom', 500)]);

        $v = $this->verifier();
        $this->assertSame('live', $v->adState('C', 'A'));
        $this->assertSame('live', $v->adState('C', 'B'));
        $this->assertSame('archived', $v->adState('C', 'D'));
        $this->assertSame('archived', $v->adState('C', 'E'));
        $this->assertSame('none', $v->adState('C', 'F'));
        $this->assertNull($v->adState('C', 'G'), 'missing status: unknown, never "gone"');
        $this->assertNull($v->adState('C', 'H'), 'unknown status: unknown, never "gone"');
        $this->assertSame('live', $v->adState('C', 'I'));
        $this->assertNull($v->adState('C', 'J'), 'eBay failing: unknown, never "gone"');
    }

    public function test_only_a_live_answer_is_remembered_across_runs_never_a_gone_one(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        Http::fake([self::URL => Http::sequence()
            ->push(['ads' => [['adStatus' => 'ACTIVE']]])
            ->push(['ads' => [['adStatus' => 'ARCHIVED']]])
            ->push(['ads' => [['adStatus' => 'ACTIVE']]])]);

        $this->assertSame('live', $this->verifier()->adState('C', 'LIVE'));
        $this->assertSame('live', $this->verifier()->adState('C', 'LIVE'), 'the next run reuses "live": less work, and it can only make the reconciler do less');
        Http::assertSentCount(1);

        $this->assertSame('archived', $this->verifier()->adState('C', 'DEAD'));
        $this->assertSame('live', $this->verifier()->adState('C', 'DEAD'), 'an "archived" answer is never cached: a re-enrollment is seen');
        Http::assertSentCount(3);
    }

    public function test_campaign_status_is_a_read_only_get_and_unknown_on_errors(): void
    {
        Http::fake([
            'https://api.ebay.com/sell/marketing/v1/ad_campaign/C1' => Http::response(['campaignStatus' => 'running']),
            'https://api.ebay.com/sell/marketing/v1/ad_campaign/C2' => Http::response(['errors' => []], 404),
        ]);

        $v = $this->verifier();
        $this->assertSame('RUNNING', $v->campaignStatus('C1'));
        $this->assertNull($v->campaignStatus('C2'));
        Http::assertSent(fn ($r) => $r->method() === 'GET');
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
    }

    public function test_listing_state_maps_getitem_answers_and_never_guesses_on_errors(): void
    {
        $answers = ['A' => 'live', 'B' => 'ended', 'C' => 'not_found', 'D' => 'foreign', 'E' => 'error', 'F' => 'sku_absent'];
        $v = new EbayApiAdMembershipVerifier(fn () => 'T', 3, 0, 'listing-test', fn (string $id) => ['state' => $answers[$id]]);

        $this->assertSame('live', $v->listingState('A'));
        $this->assertSame('gone', $v->listingState('B'));
        $this->assertSame('gone', $v->listingState('C'));
        $this->assertSame('gone', $v->listingState('D'));
        $this->assertNull($v->listingState('E'));
        $this->assertSame('live', $v->listingState('F'));
        $this->assertNull($this->verifier()->listingState('A'), 'without a GetItem lookup it never answers');
    }
}
