<?php

namespace App\Services\EbayAds;

use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;

final class EbayRelistReconcilerFactory
{
    /**
     * @param  array<string, mixed>  $options  overrides of config/ebay_reconcile.php for this run (see EbayRelistReconciler)
     */
    public static function make(string $accountKey, bool $checkEbay = true, array $options = []): EbayRelistReconciler
    {
        $account = EbayAdsAccount::make($accountKey);

        $verifier = $checkEbay
            ? new EbayApiAdMembershipVerifier(
                fn () => $accountKey === 'ebay2' ? (new Ebay2ApiService())->generateBearerToken() : (new EbayApiService())->generateBearerToken(),
                3, 400000, $accountKey,
                fn (string $itemId) => \App\Support\Marketplace\ListingManagerEbayTradingPublisher::itemState($accountKey === 'ebay2' ? 'ebaytwo' : 'ebay', $itemId)
            )
            : new NullAdMembershipVerifier();

        $defaults = [
            'retire_dead_running' => (bool) config('ebay_reconcile.retire_dead_ads_of_running_campaigns', false),
            'grace_days' => (int) config('ebay_reconcile.placeholder_grace_days', 3),
            'verify_budget_full' => (int) config('ebay_reconcile.verify_budget.full', 1500),
            'verify_budget_incremental' => (int) config('ebay_reconcile.verify_budget.incremental', 250),
        ];

        return new EbayRelistReconciler($account, $verifier, $options + $defaults);
    }
}
