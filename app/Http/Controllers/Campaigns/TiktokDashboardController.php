<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;

/**
 * TikTok dashboard: campaign table fed by the /tiktok-gmv-max-campaigns data endpoint.
 */
class TiktokDashboardController extends Controller
{
    public function index()
    {
        return view('campaign.tiktok.tiktok_dashboard');
    }
}
