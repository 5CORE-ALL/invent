<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;

/**
 * TikTok 1 Website page (/tiktok-1-website). Blank placeholder - add data endpoints here.
 */
class Tiktok1WebsiteController extends Controller
{
    public function index()
    {
        return view('campaign.tiktok.tiktok1-website', ['pageTitle' => 'TikTok 1 Website']);
    }
}
