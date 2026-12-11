<?php

namespace App\Console\Commands;

use App\Services\TikTokGmvMaxCampaignStore;
use App\Services\TikTokGmvMaxPushService;
use App\Services\TikTokSbgtRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Auto Push for /tiktok-dashboard: queues the Sbgt (suggested budget) as the TikTok daily budget of every
 * campaign where they differ. It never calls TikTok itself - rows go through TikTokGmvMaxPushService
 * (same limits and log as the manual buttons); the GitHub relay job applies them within ~5 minutes.
 *
 * Skips: Sbgt 0 (pause - TikTok's minimum budget is $1), disabled / deleted campaigns, campaigns already
 * at Sbgt, and campaigns that already have the same value pending or failed in the last 6 hours.
 */
class PushTiktokSbgtBudgets extends Command
{
    protected $signature = 'tiktok:push-sbgt-budgets
                            {--dry-run : Only list what would be queued}
                            {--respect-switch : Do nothing unless the Auto Push switch on /tiktok-dashboard is ON}
                            {--limit=0 : Stop after this many changes (0 = no limit)}';

    protected $description = 'Queue Sbgt as the TikTok daily budget of campaigns on /tiktok-dashboard where they differ';

    public function handle(): int
    {
        if ($this->option('respect-switch') && ! TikTokSbgtRule::autoPushEnabled()) {
            $this->line('Auto Push switch is OFF - nothing queued.');

            return self::SUCCESS;
        }
        if (! TikTokSbgtRule::enabled()) {
            $this->line('Sbgt rule is OFF - no suggested budgets, nothing queued.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $bands = TikTokSbgtRule::bands();
        $stats = ['queued' => 0, 'unchanged' => 0, 'skipped' => 0, 'refused' => 0];

        foreach (TikTokGmvMaxCampaignStore::rows('L30') as $c) {
            $id = (string) ($c['campaign_id'] ?? '');
            $name = (string) ($c['campaign_name'] ?? $id);
            if (! preg_match('/^\d{5,25}$/', $id)) {
                continue;
            }
            $m = TikTokSbgtRule::match((float) ($c['cost'] ?? 0), (float) ($c['gross_revenue'] ?? 0), $bands);
            $sbgt = $m['sbgt'];
            if ($sbgt === null || $sbgt < 1 || preg_match('/DISABLE|DELETE|PAUSE/i', (string) ($c['status'] ?? ''))) {
                $stats['skipped']++;

                continue;
            }
            $budget = isset($c['budget']) && $c['budget'] !== '' ? (float) $c['budget'] : null;
            if ($budget !== null && abs($budget - $sbgt) < 0.005) {
                $stats['unchanged']++;

                continue;
            }
            if ($this->alreadyQueued($id, (float) $sbgt)) {
                $stats['skipped']++;

                continue;
            }
            if ($limit > 0 && $stats['queued'] >= $limit) {
                break;
            }
            $this->line(sprintf('%s %s: $%s -> $%d%s', $id, $name, $budget === null ? '?' : number_format($budget, 2), $sbgt, $dry ? ' (dry run)' : ''));
            if ($dry) {
                $stats['queued']++;

                continue;
            }
            try {
                TikTokGmvMaxPushService::queueBudget($id, (float) $sbgt, 'auto push (Sbgt)', 'rule:sbgt_auto');
                $stats['queued']++;
            } catch (\InvalidArgumentException $e) {
                $stats['refused']++;
                $this->warn("  refused: {$e->getMessage()}");
            }
        }

        $msg = "queued {$stats['queued']}, unchanged {$stats['unchanged']}, skipped {$stats['skipped']}, refused {$stats['refused']}".($dry ? ' (dry run)' : '');
        $this->info($msg);
        if ($stats['queued'] > 0 && ! $dry) {
            Log::info('tiktok:push-sbgt-budgets '.$msg);
        }

        return self::SUCCESS;
    }

    /** Same value already waiting / being applied, or it failed recently (do not hammer TikTok every run). */
    private function alreadyQueued(string $campaignId, float $value): bool
    {
        if (! Schema::hasTable(TikTokGmvMaxPushService::TABLE)) {
            return false;
        }

        return DB::table(TikTokGmvMaxPushService::TABLE)
            ->where('campaign_id', $campaignId)
            ->where('action', 'budget')
            ->whereRaw('ABS(new_value - ?) < 0.005', [$value])
            ->where(function ($q) {
                $q->whereIn('status', ['pending', 'processing'])
                    ->orWhere(fn ($f) => $f->where('status', 'failed')->where('created_at', '>=', now()->subHours(6)));
            })
            ->exists();
    }
}
