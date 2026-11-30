<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Single switch for live Newegg promotion (ITEM_PROMOTION_DATA) submissions.
 *
 * Checked at execution time (not when a job is queued), at every layer a submission can pass through: the slab command and
 * service, NeweggPromotionService::apply/remove, and NeweggApiService::submitItemPromotions/submitXmlFeed. A queued or retried
 * job therefore hits the same guard when it runs. Default OFF; see config/newegg_promotion.php.
 */
class NeweggPromoGuard
{
    public const REQUIRED_ACK = 'I_UNDERSTAND_NEWEGG_PROMO_API_IS_UNSUPPORTED';

    /** What the configuration alone says (strict: only a literal true plus the exact acknowledgement). */
    public static function configAllows(): bool
    {
        return config('newegg_promotion.submissions_enabled') === true
            && config('newegg_promotion.acknowledgement') === self::REQUIRED_ACK;
    }

    /** Live submissions allowed? Never in the testing environment. */
    public static function enabled(): bool
    {
        if (app()->environment('testing')) {
            return false;
        }

        return self::configAllows();
    }

    public static function message(): string
    {
        return 'Newegg promotion submissions are disabled: Newegg\'s documented API cannot apply a promotion '
            .'(ITEM_PROMOTION_DATA only submits a deal request for Newegg\'s review, and returns no approval status).';
    }

    /**
     * Log a blocked attempt. Writes nothing to the database, so no false "success" record can come out of it.
     *
     * @param  array<string, mixed>  $context
     */
    public static function logBlocked(string $entryPoint, array $context = []): string
    {
        Log::warning('Newegg promotion submission blocked', ['entry_point' => $entryPoint] + $context);

        return self::message();
    }
}
