<?php

namespace App\Console\Commands;

use App\Services\AmazonAdsPauseRuleApplicator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AmazonAdsEnforceNar extends Command
{
    protected $signature = 'amazon:ads-enforce-nar
                            {--dry-run : List what would be paused without calling Amazon}';

    protected $description = 'NAR (No Ads Run): pause every NAR campaign of /amazon-ads/all that is ENABLED on Amazon, so its ads never run.';

    public function handle(AmazonAdsPauseRuleApplicator $applicator): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stats = $applicator->enforceNar($dryRun);

        Log::info('amazon:ads-enforce-nar finished', $stats + ['dry_run' => $dryRun]);

        $this->info(sprintf(
            '%d NAR campaign(s). %s %d. Already off %d. Failed %d.',
            $stats['nar'],
            $dryRun ? 'Would pause' : 'Paused',
            $stats['paused'],
            $stats['unchanged'],
            $stats['failed']
        ));
        foreach (array_slice($stats['errors'], 0, 20) as $err) {
            $this->warn('  '.$err);
        }

        return $stats['failed'] > 0 && $stats['paused'] === 0 ? 1 : 0;
    }
}
