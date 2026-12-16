<?php

namespace App\Console\Commands;

use App\Services\EbayPmtPushService;
use App\Support\PmtCategoryBidRule;
use App\Support\PmtPushProgress;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class EbayPmtRuleAutoPushCommand extends Command
{
    protected $signature = 'ebay:pmt-rule-auto-push
        {account=all : ebay1, ebay2, ebay3, or all}
        {--mismatch : Only ads whose stored C Bid differs from the PMT rule bid}';

    protected $description = 'eBay 1, 2 and 3: push the Ads Rule PMT bid (or pause the ad) while that account\'s PMT switch is on.';

    public function handle(EbayPmtPushService $apply): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $arg = strtolower(trim((string) $this->argument('account')));
        $accounts = $arg === 'all' ? PmtCategoryBidRule::ACCOUNTS : (in_array($arg, PmtCategoryBidRule::ACCOUNTS, true) ? [$arg] : []);
        if ($accounts === []) {
            $this->error('Unsupported account. Use ebay1, ebay2, ebay3, or all.');

            return self::FAILURE;
        }

        $failed = false;
        foreach ($accounts as $account) {
            $failed = $this->runAccount($apply, $account) === false || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function runAccount(EbayPmtPushService $apply, string $account): bool
    {
        $lock = Cache::lock('ebay-pmt-rule-auto-push-'.$account, 7200);
        if (! $lock->get()) {
            $this->warn($account.': PMT push already running, skip');

            return true;
        }

        // The page shows this as a progress bar at the top (GET .../campaign-ads/ebay-update-status).
        PmtPushProgress::start($account, 'Starting');
        $apply->setProgress(function (string $phase, int $percent, string $detail) use ($account): void {
            PmtPushProgress::update($account, $phase, $percent, $detail);
        });

        // eBay 1 morning / evening run: first create the missing ads (active listings with stock in no campaign),
        // otherwise they stay at 0 bidding because the push only changes bids of ads that exist.
        if ($account === 'ebay1' && ! $this->option('mismatch') && PmtCategoryBidRule::isOn($account)) {
            try {
                $enroll = app(\App\Http\Controllers\Campaigns\EbayCampaignAdsController::class)->enrollMissingWithPmt();
                $this->line(sprintf('%s PMT enroll: enrolled %d, failed %d, skipped %d%s', $account, $enroll['success'], $enroll['failed'], $enroll['skipped'], ! empty($enroll['error']) ? ' ('.$enroll['error'].')' : ''));
                foreach ($enroll['results'] as $row) {
                    if (($row['status'] ?? '') === 'failed') {
                        $this->line('  enroll failed '.$row['listing_id'].': '.mb_substr((string) ($row['reason'] ?? ''), 0, 200));
                    }
                }
            } catch (Throwable $e) {
                $this->warn($account.': PMT enroll error: '.$e->getMessage());
            }
        }

        try {
            $result = $apply->applyPmtChanged($account, (bool) $this->option('mismatch'));
        } catch (Throwable $e) {
            $this->error($account.': '.$e->getMessage());
            PmtPushProgress::finish($account, [], $e->getMessage(), false);

            return false;
        } finally {
            $apply->setProgress(null);
            $lock->release();
        }

        if (($result['error'] ?? '') === 'Ads Rule PMT is off') {
            $this->line($account.': PMT switch is off, nothing pushed');
            PmtPushProgress::finish($account, [], 'Ads Rule PMT is off, nothing pushed');

            return true;
        }
        if (! empty($result['error'])) {
            $this->error($account.': '.$result['error']);
            PmtPushProgress::finish($account, [], (string) $result['error'], false);

            return false;
        }
        if (! empty($result['stopped'])) {
            $this->warn($account.': PMT switch was turned off during the run, remaining pushes stopped');
        }
        PmtPushProgress::finish($account, [
            'success' => (int) ($result['success'] ?? 0),
            'unchanged' => (int) ($result['unchanged'] ?? 0),
            'failed' => (int) ($result['failed'] ?? 0),
            'skipped' => (int) ($result['skipped'] ?? 0),
        ], ! empty($result['stopped']) ? 'The PMT switch was turned off during the run, remaining pushes stopped' : '');

        $this->info(sprintf(
            '%s PMT: pushed %d, unchanged %d, failed %d, skipped %d',
            $account,
            (int) ($result['success'] ?? 0),
            (int) ($result['unchanged'] ?? 0),
            (int) ($result['failed'] ?? 0),
            (int) ($result['skipped'] ?? 0)
        ));

        // Why pushes failed: the most common reasons (the result rows are not stored anywhere else).
        $reasons = [];
        foreach ($result['results'] ?? [] as $row) {
            if (! in_array(strtolower((string) ($row['status'] ?? '')), ['failed', 'error'], true)) {
                continue;
            }
            $why = (string) ($row['reason'] ?? $row['error'] ?? $row['message'] ?? 'unknown');
            $why = mb_substr(preg_replace('/\d{6,}/', 'N', $why) ?? $why, 0, 200);
            $reasons[$why] = ($reasons[$why] ?? 0) + 1;
        }
        arsort($reasons);
        foreach (array_slice($reasons, 0, 8, true) as $why => $n) {
            $this->line(sprintf('  failed x%d: %s', $n, $why));
        }

        return true;
    }
}
