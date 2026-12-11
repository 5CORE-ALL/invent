<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;

/**
 * FB Shop Ads page (/fb-shop-ads). Blank placeholder - add data endpoints here.
 */
class FbShopAdsController extends Controller
{
    public function index()
    {
        return view('campaign.fb-shop.fb-shop-ads', ['pageTitle' => 'FB Shop Ads']);
    }
}
