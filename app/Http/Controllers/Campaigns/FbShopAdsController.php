<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\FacebookAllAdsSheet;

/**
 * FB Shop Ads page (/fb-shop-ads): the /facebook-all-ads-sheet table (same data, columns, filters and
 * pushes) restricted to the campaigns whose CH column is "FB Shop".
 */
class FbShopAdsController extends Controller
{
    public function index()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'         => 'all',
            'pageTitle'        => 'FB Shop Ads',
            'pageSubtitle'     => 'Campaigns tagged CH = FB Shop',
            'allowedAdTypes'   => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes' => true,
            'chOptions'        => FacebookAllAdsSheet::CH_OPTIONS,
            'chFilter'         => 'FB Shop',
        ]);
    }
}
