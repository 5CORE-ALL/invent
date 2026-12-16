<?php

namespace App\Services\EbayAds;

use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;

final class EbayRelistReconcilerFactory
{
    public static function make(string $accountKey, bool $checkEbay = true): EbayRelistReconciler
    {
        $account = EbayAdsAccount::make($accountKey);

        $verifier = $checkEbay
            ? new EbayApiAdMembershipVerifier(
                fn () => $accountKey === 'ebay2' ? (new Ebay2ApiService())->generateBearerToken() : (new EbayApiService())->generateBearerToken()
            )
            : new NullAdMembershipVerifier();

        return new EbayRelistReconciler($account, $verifier);
    }
}
