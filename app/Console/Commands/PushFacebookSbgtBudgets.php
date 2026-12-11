<?php

namespace App\Console\Commands;

use App\Http\Controllers\FacebookAllAdsSheetController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Bring the daily budget on Meta in line with the Sbgt column of
 * /facebook-all-ads-sheet.
 *
 * Why this exists: Sbgt is recalculated from spend / sales / lifetime ACOS every time the
 * numbers move, but Meta only changes when somebody presses "Push SBGT" (or runs a one-off
 * CLI). In between, the budget on Meta and the number on the site silently differ.
 *
 * Safety rules (same spirit as facebook:apply-sbgt-rule):
 *   • Only ACTIVE campaigns are touched — a paused campaign is never turned on here.
 *   • Only the budget is written (status is never sent).
 *   • Pause decisions (Sbgt 0) are left to facebook:apply-sbgt-rule.
 *   • Campaigns without a campaign-level daily budget (budget on the ad sets) are skipped.
 *   • Every change is logged to meta_action_logs (request_payload.source = sbgt_budget_reconcile).
 */
class PushFacebookSbgtBudgets extends Command
{
    protected $signature = 'facebook:push-sbgt-budgets
                            {--dry-run : Only list what would change}
                            {--respect-switch : Do nothing unless the Auto Push switch on /facebook-all-ads-sheet is ON}
                            {--limit=0 : Stop after this many changes (0 = no limit)}
                            {--user= : User id to record in meta_action_logs (default 0 = system)}';

    protected $description = 'Set the daily budget of ACTIVE Meta campaigns to the Sbgt shown on /facebook-all-ads-sheet where they differ';

    public function handle(): int
    {
        if (! Schema::hasTable('meta_campaigns') || ! Schema::hasTable('meta_action_logs')) {
            $this->error('Missing tables meta_campaigns / meta_action_logs.');

            return 1;
        }
        $token = (string) config('services.meta.access_token');
        if ($token === '') {
            $this->error('META_ACCESS_TOKEN is not set.');

            return 1;
        }

        if ($this->option('respect-switch') && ! FacebookAllAdsSheetController::budgetPushIsOn()) {
            $this->line('Auto Push switch is OFF — nothing pushed.');

            return 0;
        }

        $dry    = (bool) $this->option('dry-run');
        $limit  = max(0, (int) $this->option('limit'));
        $userId = (int) ($this->option('user') ?: 0);
        $base   = 'https://graph.facebook.com/' . (config('services.meta.api_version') ?: 'v21.0');

        @set_time_limit(0);

        // Compare against what Meta has RIGHT NOW, not a cached copy.
        FacebookAllAdsSheetController::forgetLiveMetaDailyBudgets();
        $controller = app(FacebookAllAdsSheetController::class);
        $view = $controller->getMergedView(null, null);
        $rows = is_array($view) ? ($view['data'] ?? []) : [];
        if (! $rows) {
            $this->warn('No sheet rows — nothing to do.');

            return 0;
        }

        $stats = ['changed' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        $seen  = [];
        $queue = [];
        foreach ($rows as $r) {
            $cid = trim((string) ($r['CAMPAIGN ID'] ?? ''));
            if (! preg_match('/^\d{6,}$/', $cid) || isset($seen[$cid])) {
                continue;
            }
            $seen[$cid] = true;

            $sbgt = $r['Sbgt'] ?? null;
            // Blank Sbgt = no recommendation; pause rows are handled elsewhere.
            if ($sbgt === null || $sbgt === '' || ! empty($r['_pause']) || (float) $sbgt <= 0) {
                $stats['skipped']++;
                continue;
            }
            // The Status column is overlaid with Meta's effective status ("active" / "inactive" / ...).
            if (strtolower(trim((string) ($r['Status'] ?? ''))) !== 'active') {
                $stats['skipped']++;
                continue;
            }
            $queue[$cid] = [(float) $sbgt, (string) ($r['Campaign name'] ?? '')];
        }

        $budgets = $controller->liveMetaDailyBudgets(array_keys($queue));

        foreach ($queue as $cid => [$sbgt, $name]) {
            if (! array_key_exists($cid, $budgets) || $budgets[$cid] === null) {
                $stats['skipped']++; // budget is on the ad sets, or campaign isn't on the sheet's account
                continue;
            }
            $current = (float) $budgets[$cid];
            if (abs($current - $sbgt) < 0.01) {
                $stats['unchanged']++;
                continue;
            }

            $this->line(sprintf('%s  $%s -> $%s  %s', $cid, number_format($current, 2), number_format($sbgt, 2), mb_substr($name, 0, 60)));
            if ($dry) {
                $stats['changed']++;
                if ($limit && $stats['changed'] >= $limit) {
                    break;
                }
                continue;
            }

            $outcome = $this->setBudget($base, $token, $cid, $sbgt, $current, $userId);
            if ($outcome === true) {
                $stats['changed']++;
            } else {
                $stats['failed']++;
                $this->warn("{$cid}: {$outcome}");
                // Expired / invalid token: every further call would fail the same way.
                if (str_contains((string) $outcome, 'access token') || str_contains((string) $outcome, 'OAuth')) {
                    $this->error('Meta token problem — stopping.');
                    break;
                }
            }
            if ($limit && $stats['changed'] >= $limit) {
                break;
            }
            usleep(150000);
        }

        if (! $dry) {
            FacebookAllAdsSheetController::forgetLiveMetaDailyBudgets();
        }

        $summary = ($dry ? '[dry-run] ' : '')
            . "changed {$stats['changed']}, already equal {$stats['unchanged']}, skipped {$stats['skipped']}, failed {$stats['failed']}";
        $this->info($summary);
        Log::info('facebook:push-sbgt-budgets ' . $summary);

        return $stats['failed'] > 0 ? 1 : 0;
    }

    /** @return true|string  true on success, otherwise the error message */
    private function setBudget(string $base, string $token, string $cid, float $sbgt, float $previous, int $userId)
    {
        $minor = (int) round($sbgt * 100);
        try {
            $resp = Http::asForm()->timeout(20)->post("{$base}/{$cid}", [
                'access_token' => $token,
                'daily_budget' => $minor,
            ]);
            $body = $resp->json() ?? [];
            $ok   = $resp->successful() && (($body['success'] ?? false) === true || isset($body['id']));
            $err  = $ok ? null : ($body['error']['message'] ?? ('HTTP ' . $resp->status()));

            DB::table('meta_action_logs')->insert([
                'user_id'            => $userId,
                'action_type'        => 'update_budget',
                'entity_type'        => 'campaign',
                'entity_meta_id'     => $cid,
                'status'             => $ok ? 'success' : 'failed',
                'request_payload'    => json_encode([
                    'daily_budget' => $minor,
                    'sbgt'         => $sbgt,
                    'previous'     => $previous,
                    'source'       => 'sbgt_budget_reconcile',
                ]),
                'response_payload'   => json_encode($body),
                'error_message'      => $err,
                'meta_error_code'    => $ok ? null : (string) ($body['error']['code'] ?? ''),
                'meta_error_message' => $ok ? null : ($body['error']['error_user_msg'] ?? $body['error']['message'] ?? null),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            if ($ok) {
                DB::table('meta_campaigns')->where('meta_id', $cid)
                    ->update(['daily_budget' => $sbgt, 'updated_at' => now()]);

                return true;
            }

            return (string) $err;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }
}
