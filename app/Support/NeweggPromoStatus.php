<?php

namespace App\Support;

/**
 * Honest status of a Newegg promotion record. A feed that Newegg accepted is only a submitted deal request: it is never
 * "active", "pushed" or "applied". Approval is only ever shown when a person has verified it in Seller Portal and recorded
 * it (PROMO_VERIFIED_STATUS + PROMO_VERIFIED_BY); nothing in the code sets those keys.
 *
 * Keys read from newegg_data_views.value:
 *   PROMO_PCT + PROMO_BASE   written only after a feed was accepted (all records created so far)  -> Feed Accepted – Status Unknown
 *   PROMO_FEED_STATE         optional: pending | accepted | rejected
 *   PROMO_VERIFIED_STATUS    optional, with PROMO_VERIFIED_BY: under_review | approved | declined
 */
class NeweggPromoStatus
{
    public const NOT_SUBMITTED = 'not_submitted';

    public const SUBMISSION_PENDING = 'submission_pending';

    public const FEED_ACCEPTED = 'feed_accepted_unknown';

    public const FEED_REJECTED = 'feed_rejected';

    public const UNDER_REVIEW = 'under_review_verified';

    public const APPROVED = 'approved_verified';

    public const DECLINED = 'declined_verified';

    public const LABELS = [
        self::NOT_SUBMITTED => 'Not Submitted',
        self::SUBMISSION_PENDING => 'Submission Pending',
        self::FEED_ACCEPTED => 'Feed Accepted – Status Unknown',
        self::FEED_REJECTED => 'Feed Rejected',
        self::UNDER_REVIEW => 'Under Review – Manually Verified',
        self::APPROVED => 'Approved – Manually Verified',
        self::DECLINED => 'Declined – Manually Verified',
    ];

    private const VERIFIED = [
        'under_review' => self::UNDER_REVIEW,
        'approved' => self::APPROVED,
        'declined' => self::DECLINED,
    ];

    public static function label(string $state): string
    {
        return self::LABELS[$state] ?? self::LABELS[self::NOT_SUBMITTED];
    }

    /** @param  array<string, mixed>  $value  newegg_data_views.value of one SKU */
    public static function fromValue(array $value): string
    {
        $verified = strtolower(trim((string) ($value['PROMO_VERIFIED_STATUS'] ?? '')));
        if (isset(self::VERIFIED[$verified]) && trim((string) ($value['PROMO_VERIFIED_BY'] ?? '')) !== '') {
            return self::VERIFIED[$verified];
        }

        $feed = strtolower(trim((string) ($value['PROMO_FEED_STATE'] ?? '')));
        if ($feed === 'pending') {
            return self::SUBMISSION_PENDING;
        }
        if ($feed === 'rejected') {
            return self::FEED_REJECTED;
        }
        if ($feed === 'accepted') {
            return self::FEED_ACCEPTED;
        }

        if (isset($value['PROMO_PCT'], $value['PROMO_BASE'])) {
            return self::FEED_ACCEPTED;
        }

        return self::NOT_SUBMITTED;
    }

    /**
     * Count records per state (SKUs without a promotion record are not counted).
     *
     * @param  iterable<array<string, mixed>>  $values
     * @return list<array{key: string, label: string, count: int}>
     */
    public static function summarize(iterable $values): array
    {
        $counts = [];
        foreach ($values as $v) {
            $state = self::fromValue((array) $v);
            if ($state === self::NOT_SUBMITTED) {
                continue;
            }
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }
        $out = [];
        foreach (self::LABELS as $key => $label) {
            if (isset($counts[$key])) {
                $out[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
            }
        }

        return $out;
    }
}
