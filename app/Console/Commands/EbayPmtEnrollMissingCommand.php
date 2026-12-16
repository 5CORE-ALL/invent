<?php

namespace App\Console\Commands;

use App\Http\Controllers\Campaigns\EbayCampaignAdsController;
use Illuminate\Console\Command;

class EbayPmtEnrollMissingCommand extends Command
{
    protected $signature = 'ebay:pmt-enroll-missing
        {--dry-run : Show what would be enrolled without calling eBay}
        {--limit= : Max listings to enroll}';

    protected $description = 'eBay 1: create the ad (with the Ads Rule PMT bid) for active listings with stock that are in no campaign, so they do not stay at 0 bidding.';

    public function handle(): int
    {
        $limit = $this->option('limit');
        $out = app(EbayCampaignAdsController::class)->enrollMissingWithPmt(
            (bool) $this->option('dry-run'),
            is_numeric($limit) ? (int) $limit : null
        );

        if (! empty($out['error'])) {
            $this->error($out['error']);

            return self::FAILURE;
        }

        $this->info(sprintf('ebay1 PMT enroll: enrolled %d, failed %d, skipped %d', $out['success'], $out['failed'], $out['skipped']));
        foreach ($out['results'] as $row) {
            if ($this->output->isVerbose() || ($row['status'] ?? '') !== 'enrolled') {
                $this->line(sprintf('  %s %s %s %s', $row['listing_id'], $row['sku'] ?? '', $row['status'] ?? '', $row['bid'] ?? ($row['reason'] ?? '')));
            }
        }

        return self::SUCCESS;
    }
}
