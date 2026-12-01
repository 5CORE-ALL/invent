<?php

namespace App\Services;

/**
 * TikTok 2 campaign-level GMV Max numbers. Same shape as TikTok 1, separate table.
 * Filled by the GitHub Actions job through TikTokGmvMaxIngestController::campaignsTwo().
 */
class TikTok2GmvMaxCampaignStore extends TikTokGmvMaxCampaignStore
{
    public const TABLE = 'tiktok2_gmv_max_campaigns';
}
