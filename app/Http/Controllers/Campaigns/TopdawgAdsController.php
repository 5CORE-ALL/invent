<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;

/**
 * TopDawg Ads page (/topdawg-ads). Blank placeholder - add data endpoints here.
 */
class TopdawgAdsController extends Controller
{
    public function index()
    {
        return view('campaign.topdawg.topdawg-ads', ['pageTitle' => 'TopDawg Ads']);
    }
}
