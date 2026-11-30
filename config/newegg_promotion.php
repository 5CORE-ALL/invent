<?php

/*
|--------------------------------------------------------------------------
| Newegg promotion (ITEM_PROMOTION_DATA) submissions
|--------------------------------------------------------------------------
|
| Newegg's ITEM_PROMOTION_DATA feed is a *deal request* for Newegg's promotion team (Marketplace Deal Center / Campaigns),
| not a discount that goes live. Newegg's documented API cannot create a Product Discount, register items to a named
| campaign without a Tab ID, or return a deal's approval status. Live submissions are therefore OFF.
|
| Submissions only run when BOTH are set (see App\Support\NeweggPromoGuard):
|   NEWEGG_PROMO_SUBMISSIONS_ENABLED=true
|   NEWEGG_PROMO_SUBMISSIONS_ACK=I_UNDERSTAND_NEWEGG_PROMO_API_IS_UNSUPPORTED
| and they never run when APP_ENV=testing. Only the literal text "true" enables it; "yes", "1", "on" or a missing
| acknowledgement leave it off.
*/

return [
    // env() turns the literal text "true" into boolean true; anything else ("1", "yes", "on", "", unset) stays off.
    'submissions_enabled' => env('NEWEGG_PROMO_SUBMISSIONS_ENABLED', false) === true,

    'acknowledgement' => (string) env('NEWEGG_PROMO_SUBMISSIONS_ACK', ''),
];
