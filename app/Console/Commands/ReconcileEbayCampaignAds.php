<?php

namespace App\Console\Commands;

use App\Services\EbayAds\EbayRelistReconcilerFactory;
use App\Services\EbayAds\ReconcilePlan;
use Illuminate\Console\Command;

/**
 * Self-healing reconciliation of eBay campaign-ad rows after SKU relists. See {@see \App\Services\EbayAds\EbayRelistReconciler}.
 *
 * Never creates, moves or deletes anything on eBay. eBay is only READ (to confirm campaign membership).
 * A non-zero exit code makes the scheduler's failure hook (cron monitor) raise an alert.
 */
class ReconcileEbayCampaignAds extends Command
{
    protected $signature = 'ebay:reconcile-campaign-ads
        {--account=ebay1 : ebay1 | ebay2}
        {--mode=incremental : incremental (rows/SKUs changed since the last good run) | full (everything)}
        {--dry-run : Print what would change; writes NOTHING (no data, no run log)}
        {--no-ebay-check : Do not call eBay; campaign rows that need a membership check stay flagged "unverified"}
        {--force : Apply a plan that trips the mass-change safety guard (only after reviewing a dry run)}
        {--retire-dead-running : For THIS run only: also retire rows of RUNNING campaigns whose ad eBay confirms is ARCHIVED / gone (needs approval; see config/ebay_reconcile.php)}
        {--verify-budget= : Max eBay membership checks for this run (default from config)}
        {--samples=8 : Sample rows to print per category in the report}';

    protected $description = 'Detect eBay relists and heal campaign-ad rows (remap/archive ghosts, fill SKUs, queue what needs a person)';

    public function handle(): int
    {
        $account = (string) $this->option('account');
        $dry = (bool) $this->option('dry-run');

        try {
            $options = [];
            if ($this->option('retire-dead-running')) {
                $options['retire_dead_running'] = true;
            }
            if ($this->option('verify-budget') !== null && is_numeric($this->option('verify-budget'))) {
                $options['verify_budget_full'] = $options['verify_budget_incremental'] = max(0, (int) $this->option('verify-budget'));
            }
            $result = EbayRelistReconcilerFactory::make($account, ! $this->option('no-ebay-check'), $options)
                ->run((string) $this->option('mode'), $dry, (bool) $this->option('force'));
        } catch (\Throwable $e) {
            $this->error('Reconcile failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($result['status'] === 'skipped_locked') {
            $this->warn('Another reconcile run for '.$account.' is still running; skipped.');

            return self::SUCCESS;
        }

        $this->info(($dry ? '[DRY RUN — nothing written] ' : '').$account.' reconcile ('.$result['mode'].') done.');
        $this->printStats($result['stats']);
        if ($dry && $result['plan'] instanceof ReconcilePlan) {
            $this->printPlan($result['plan'], max(1, (int) $this->option('samples')));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $stats */
    private function printStats(array $stats): void
    {
        $rows = [];
        foreach ($stats as $k => $v) {
            $rows[] = [$k, is_array($v) ? json_encode($v) : (string) $v];
        }
        $this->table(['metric', 'value'], $rows);
    }

    private function printPlan(ReconcilePlan $plan, int $samples): void
    {
        $byReason = [];
        foreach ($plan->actions as $a) {
            $byReason[$a['kind'].' / '.($a['reason'] ?? '').(! empty($a['verified']) ? '  [eBay-verified]' : '')][] = $a;
        }
        ksort($byReason);
        $this->line('');
        $this->info('Planned changes');
        foreach ($byReason as $label => $list) {
            $this->line("  {$label}: ".count($list));
            foreach (array_slice($list, 0, $samples) as $a) {
                $this->line(sprintf('      row #%d  %s%s  sku=%s', $a['row_id'], $a['listing_id'], isset($a['new_listing_id']) && $a['new_listing_id'] ? ' → '.$a['new_listing_id'] : '', $a['sku'] ?: '-'));
            }
        }

        $flags = [];
        foreach ($plan->flags as $f) {
            $flags[$f['type'].' / '.$f['reason']][] = $f;
        }
        ksort($flags);
        $this->line('');
        $this->info('Review queue (flagged, NOT changed)');
        foreach ($flags as $label => $list) {
            $this->line("  {$label}: ".count($list));
            foreach (array_slice($list, 0, $samples) as $f) {
                $this->line(sprintf('      %s  sku=%s  campaign=%s%s', $f['listing_id'], $f['sku'] ?: '-', $f['campaign_name'] ?: '-', $f['new_listing_id'] ? '  new='.$f['new_listing_id'] : ''));
            }
        }
    }
}
