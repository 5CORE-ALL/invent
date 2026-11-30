<?php

namespace Tests\Unit;

use App\Support\NeweggPromoStatus;
use PHPUnit\Framework\TestCase;

class NeweggPromoStatusTest extends TestCase
{
    public function test_a_record_written_after_an_accepted_feed_is_never_active_or_applied(): void
    {
        $legacy = ['PROMO_PCT' => 10.0, 'PROMO_BASE' => 65.2, 'PROMO_PRICE' => 58.68, 'PROMO_REQUEST_ID' => '26X6Z8T75AFNN', 'PROMO_END' => 1797119999];

        $state = NeweggPromoStatus::fromValue($legacy);
        $this->assertSame(NeweggPromoStatus::FEED_ACCEPTED, $state);
        $this->assertSame('Feed Accepted – Status Unknown', NeweggPromoStatus::label($state));
    }

    public function test_no_record_means_not_submitted(): void
    {
        $this->assertSame(NeweggPromoStatus::NOT_SUBMITTED, NeweggPromoStatus::fromValue([]));
        $this->assertSame('Not Submitted', NeweggPromoStatus::label(NeweggPromoStatus::NOT_SUBMITTED));
        $this->assertSame(NeweggPromoStatus::NOT_SUBMITTED, NeweggPromoStatus::fromValue(['PEF_PRMT_PCT' => 10]));
    }

    public function test_feed_states(): void
    {
        $this->assertSame(NeweggPromoStatus::SUBMISSION_PENDING, NeweggPromoStatus::fromValue(['PROMO_FEED_STATE' => 'pending']));
        $this->assertSame(NeweggPromoStatus::FEED_REJECTED, NeweggPromoStatus::fromValue(['PROMO_FEED_STATE' => 'rejected']));
        $this->assertSame(NeweggPromoStatus::FEED_ACCEPTED, NeweggPromoStatus::fromValue(['PROMO_FEED_STATE' => 'accepted']));
    }

    public function test_approval_only_counts_when_a_person_verified_it(): void
    {
        $base = ['PROMO_PCT' => 10.0, 'PROMO_BASE' => 50.0];

        // Verification status without who verified it is ignored: feed acceptance never becomes approval.
        $this->assertSame(NeweggPromoStatus::FEED_ACCEPTED, NeweggPromoStatus::fromValue($base + ['PROMO_VERIFIED_STATUS' => 'approved']));
        $this->assertSame(NeweggPromoStatus::FEED_ACCEPTED, NeweggPromoStatus::fromValue($base + ['PROMO_VERIFIED_STATUS' => 'approved', 'PROMO_VERIFIED_BY' => ' ']));

        $by = ['PROMO_VERIFIED_BY' => 'owner'];
        $this->assertSame(NeweggPromoStatus::UNDER_REVIEW, NeweggPromoStatus::fromValue($base + $by + ['PROMO_VERIFIED_STATUS' => 'under_review']));
        $this->assertSame(NeweggPromoStatus::APPROVED, NeweggPromoStatus::fromValue($base + $by + ['PROMO_VERIFIED_STATUS' => 'Approved']));
        $this->assertSame(NeweggPromoStatus::DECLINED, NeweggPromoStatus::fromValue($base + $by + ['PROMO_VERIFIED_STATUS' => 'declined']));
        $this->assertSame('Approved – Manually Verified', NeweggPromoStatus::label(NeweggPromoStatus::APPROVED));
        $this->assertSame('Declined – Manually Verified', NeweggPromoStatus::label(NeweggPromoStatus::DECLINED));
        $this->assertSame('Under Review – Manually Verified', NeweggPromoStatus::label(NeweggPromoStatus::UNDER_REVIEW));
    }

    public function test_summary_counts_only_recorded_promotions(): void
    {
        $summary = NeweggPromoStatus::summarize([
            ['PROMO_PCT' => 10, 'PROMO_BASE' => 1],
            ['PROMO_PCT' => 5, 'PROMO_BASE' => 2],
            ['PROMO_FEED_STATE' => 'rejected'],
            ['PEF_PRMT_PCT' => 10],
        ]);

        $this->assertSame([
            ['key' => 'feed_accepted_unknown', 'label' => 'Feed Accepted – Status Unknown', 'count' => 2],
            ['key' => 'feed_rejected', 'label' => 'Feed Rejected', 'count' => 1],
        ], $summary);
    }
}
