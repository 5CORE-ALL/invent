<?php

namespace App\Services\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Health of the Fluf -> Shopify -> /depop/sheet, /vinted/sheet pipeline.
 *
 * The pipeline has three hops and each one fails differently:
 *   1. Fluf creates Shopify orders           (outside this app; Fluf login / subscription / store connection)
 *   2. shopify:sync-orders -> shopify_raw_orders   (Shopify API token, rate limits)
 *   3. fluf:sync-sales -> depop_sales_data / vinted_sales_data   (this app)
 *
 * evaluate() is pure (facts in, alerts out) so every rule is unit tested without a database.
 * gather() reads the facts from the database.
 */
class FlufSyncHealth
{
    public const CHANNELS = ['depop', 'vinted'];

    public const CACHE_SHOPIFY_AUTH_FAILED = 'shopify_sync_auth_failed_at';

    /**
     * @param  array<string, mixed>  $facts   see gather()
     * @param  array<string, mixed>  $config  see config/fluf.php
     * @return list<array{code: string, channel: string, severity: string, message: string}>
     */
    public function evaluate(array $facts, array $config): array
    {
        /** @var CarbonInterface $now */
        $now = $facts['now'];
        $alerts = [];
        $add = function (string $code, string $channel, string $severity, string $message) use (&$alerts): void {
            $alerts[] = compact('code', 'channel', 'severity', 'message');
        };

        // ── Hop 2: Shopify -> shopify_raw_orders ────────────────────────────────
        $shopifyStale = false;
        $shopifyLatest = $facts['shopify_latest_order_date'] ?? null;
        if ($shopifyLatest === null) {
            $shopifyStale = true;
            $add('shopify_stale', 'shopify', 'critical', 'shopify_raw_orders is empty. Run php artisan shopify:sync-orders --days=60.');
        } else {
            $hours = Carbon::parse($shopifyLatest)->endOfDay()->diffInHours($now, false);
            if ($hours > (int) $config['shopify_stale_hours']) {
                $shopifyStale = true;
                $add('shopify_stale', 'shopify', 'critical', sprintf(
                    'Newest order in shopify_raw_orders is %s (%dh ago). shopify:sync-orders is not delivering: check SHOPIFY_ACCESS_TOKEN, the scheduler and storage/logs.',
                    $shopifyLatest, $hours
                ));
            }
        }

        $authFailedAt = $facts['shopify_auth_failed_at'] ?? null;
        if ($authFailedAt !== null && Carbon::parse($authFailedAt)->greaterThan($now->copy()->subHours(24))) {
            $add('shopify_auth_failed', 'shopify', 'critical', sprintf(
                'Shopify rejected the Admin API token at %s (HTTP 401/403). Create or re-authorise the custom app in Shopify admin (Settings > Apps > Develop apps), then update SHOPIFY_ACCESS_TOKEN in .env and run php artisan config:cache.',
                Carbon::parse($authFailedAt)->toDateTimeString()
            ));
        }

        // ── Per channel ─────────────────────────────────────────────────────────
        $silent = [];
        $proofs = [];
        foreach (self::CHANNELS as $channel) {
            $c = $facts['channels'][$channel] ?? [];
            $label = ucfirst($channel);

            // Hop 3: did our own sync run?
            $lastSuccess = $c['last_success_at'] ?? null;
            if ($lastSuccess === null || Carbon::parse($lastSuccess)->lt($now->copy()->subMinutes((int) $config['sync_stale_minutes']))) {
                $add('sync_not_running', $channel, 'critical', sprintf(
                    '%s: fluf:sync-sales has not finished successfully since %s (limit %d min). Check the scheduler / cron (php artisan schedule:list) and storage/logs.',
                    $label,
                    $lastSuccess ? Carbon::parse($lastSuccess)->toDateTimeString() : 'ever (table empty or not migrated)',
                    $config['sync_stale_minutes']
                ));
            }

            if ((int) ($c['consecutive_failures'] ?? 0) >= (int) $config['max_consecutive_failures']) {
                $add('sync_repeated_failures', $channel, 'critical', sprintf(
                    '%s: the last %d fluf:sync-sales runs failed. Last error: %s',
                    $label, (int) $c['consecutive_failures'], (string) ($c['last_error'] ?: 'unknown (see storage/logs)')
                ));
            }

            // Hop 1: is Fluf still creating orders?
            // A quiet marketplace is normal (Vinted went 15 days without a sale in Nov 2026), so silence alone
            // is only a WARNING. It becomes CRITICAL when an independent source proves sales exist that never
            // reached Shopify (the Depop sales export is newer than the newest Depop-tagged Shopify order).
            $lastOrder = $c['last_tagged_order_date'] ?? null;
            $limitDays = (int) ($config['silent_days'][$channel] ?? 5);
            $daysSilent = $lastOrder === null
                ? null
                : (int) Carbon::parse($lastOrder)->startOfDay()->diffInDays($now->copy()->startOfDay(), false);

            $proof = false;
            $exportLatest = $c['export_latest_sale_date'] ?? null;
            if ($exportLatest !== null && ($lastOrder === null
                || Carbon::parse($exportLatest)->startOfDay()->diffInDays(Carbon::parse($lastOrder)->startOfDay(), false) < -(int) ($config['proof_gap_days'] ?? 2))) {
                $proof = true;
                $proofs[$channel] = true;
                if (! $shopifyStale) {
                    $add('sales_not_delivered', $channel, 'critical', sprintf(
                        '%s: the %s sales export shows sales up to %s but the newest %s-tagged Shopify order is %s. Real sales are not reaching Shopify: Fluf has stopped creating %s orders.',
                        $label, $label, $exportLatest, $channel, $lastOrder ?? 'none', $label
                    ));
                }
            }

            if ($lastOrder === null || $daysSilent > $limitDays) {
                $silent[$channel] = true;
                if (! $shopifyStale && ! $proof) { // stale Shopify = hop 2 problem; proof already raised the critical alert
                    $add('channel_silent', $channel, 'warning', sprintf(
                        '%s: no new %s-tagged Shopify order since %s (%s days, limit %d) while other Shopify orders keep arriving. This may just be a quiet period; if %s is selling, Fluf has stopped creating %s orders.',
                        $label, $channel, $lastOrder ?? 'ever', $daysSilent ?? 'n/a', $limitDays, $label, $label
                    ));
                }
            }

            // Hop 2 -> 3: orders that are in Shopify but missing from the sales table.
            $missing = (int) ($c['missing_from_sheet'] ?? 0);
            if ($missing > 0) {
                $add('missing_from_sales_table', $channel, 'warning', sprintf(
                    '%s: %d Shopify order line(s) from the last %d days are not in %s. Run php artisan fluf:sync-sales %s --days=%d (it is idempotent).',
                    $label, $missing, (int) $config['reconcile_days'], $channel.'_sales_data', $channel, (int) $config['reconcile_days']
                ));
            }
        }

        // Both channels silent while Shopify is healthy = the Fluf connection itself is the suspect.
        // Critical only when sales are proven to exist; otherwise it may just be two quiet marketplaces.
        if (! $shopifyStale && count($silent) === count(self::CHANNELS)) {
            $add('fluf_connection_suspected', 'fluf', $proofs !== [] ? 'critical' : 'warning',
                'Neither Depop nor Vinted orders have arrived. Fluf credentials/subscription cannot be read from this app, so this is the signal for an expired Fluf login or connection: sign in to Fluf as the account owner and reconnect the Depop and Vinted stores (check the Fluf subscription/billing too).'
            );
        }

        return $alerts;
    }

    /**
     * @return array<string, mixed>
     */
    public function gather(?CarbonInterface $now = null, ?int $reconcileDays = null): array
    {
        $now ??= Carbon::now();
        $reconcileDays ??= (int) config('fluf.reconcile_days', 14);

        $facts = [
            'now' => $now,
            'shopify_latest_order_date' => Schema::hasTable('shopify_raw_orders') ? DB::table('shopify_raw_orders')->max('order_date') : null,
            'shopify_auth_failed_at' => Cache::get(self::CACHE_SHOPIFY_AUTH_FAILED),
            'channels' => [],
        ];

        foreach (self::CHANNELS as $channel) {
            $cfg = FlufMarketplaceSalesSync::CHANNELS[$channel];
            $table = $cfg['table'];
            $other = $channel === 'depop' ? 'vinted' : 'depop';

            $row = [
                'last_run_at' => null, 'last_success_at' => null, 'last_status' => null, 'last_error' => null,
                'consecutive_failures' => 0, 'last_tagged_order_date' => null, 'last_sheet_sale_date' => null,
                'missing_from_sheet' => 0, 'export_latest_sale_date' => null,
            ];
            if ($channel === 'depop' && Schema::hasTable('depop_ads_sheet_rows')) {
                // The Depop sales export is an independent record of real Depop sales.
                $row['export_latest_sale_date'] = DB::table('depop_ads_sheet_rows')->max('sale_date');
            }

            if (Schema::hasTable('fluf_sync_runs')) {
                $runs = DB::table('fluf_sync_runs')->where('channel', $channel)->orderByDesc('id')->limit(25)->get(['status', 'error', 'finished_at', 'created_at']);
                if ($runs->isNotEmpty()) {
                    $row['last_run_at'] = $runs[0]->finished_at ?? $runs[0]->created_at;
                    $row['last_status'] = $runs[0]->status;
                    $row['last_error'] = $runs[0]->error;
                }
                foreach ($runs as $run) {
                    if ($run->status === 'success') {
                        break;
                    }
                    $row['consecutive_failures']++;
                }
                $row['last_success_at'] = DB::table('fluf_sync_runs')->where('channel', $channel)->where('status', 'success')->max('finished_at');
            }

            if (Schema::hasTable('shopify_raw_orders')) {
                $tagged = fn ($q, string $p = '') => $q
                    ->where(function ($w) use ($channel, $p) {
                        $w->whereRaw('LOWER(COALESCE('.$p.'tags,"")) LIKE ?', ['%'.$channel.'%'])
                            ->orWhereRaw('LOWER(COALESCE('.$p.'source_name,"")) LIKE ?', ['%'.$channel.'%']);
                    })
                    ->whereRaw('LOWER(CONCAT(COALESCE('.$p.'tags,""), " ", COALESCE('.$p.'source_name,""))) NOT LIKE ?', ['%'.$other.'%']);

                $row['last_tagged_order_date'] = $tagged(DB::table('shopify_raw_orders'))->max('order_date');

                if (Schema::hasTable($table) && Schema::hasColumn($table, 'shopify_order_id')) {
                    $row['missing_from_sheet'] = (int) $tagged(DB::table('shopify_raw_orders as r'), 'r.')
                        ->leftJoin($table.' as s', function ($j) {
                            $j->on('s.shopify_order_id', '=', 'r.order_id')->on('s.shopify_line_item_id', '=', 'r.line_item_id');
                        })
                        ->whereNull('s.id')
                        ->where('r.order_date', '>=', $now->copy()->subDays($reconcileDays)->toDateString())
                        ->where('r.order_date', '<', $now->copy()->startOfDay()->toDateString())
                        ->whereNotIn(DB::raw('LOWER(TRIM(COALESCE(r.financial_status,"")))'), ['voided', 'refunded'])
                        ->whereRaw('LOWER(COALESCE(r.tags,"")) NOT LIKE ?', ['%cancel%'])
                        ->count();
                }
            }
            if (Schema::hasTable($table)) {
                $row['last_sheet_sale_date'] = DB::table($table)->max('sale_date');
            }

            $facts['channels'][$channel] = $row;
        }

        return $facts;
    }

    /**
     * Store one run of fluf:sync-sales for a channel. Never throws: monitoring must not break the sync.
     *
     * @param  array<string, mixed>  $result  FlufMarketplaceSalesSync::sync() result (or a failure stub)
     */
    public function recordRun(string $channel, array $result, ?CarbonInterface $startedAt = null, ?string $error = null): void
    {
        try {
            if (! Schema::hasTable('fluf_sync_runs')) {
                return;
            }
            $failed = (int) ($result['failed'] ?? 0);
            $status = $error !== null ? 'failed' : ($failed > 0 ? 'partial' : 'success');
            DB::table('fluf_sync_runs')->insert([
                'channel' => $channel,
                'status' => $status,
                'found' => (int) ($result['found'] ?? 0),
                'added' => (int) ($result['added'] ?? 0),
                'updated' => (int) ($result['updated'] ?? 0),
                'removed' => (int) ($result['removed'] ?? 0),
                'skipped' => (int) ($result['skipped'] ?? 0),
                'failed' => $failed,
                'error' => $error !== null ? mb_substr(self::scrub($error), 0, 500) : null,
                'started_at' => ($startedAt ?? Carbon::now()),
                'finished_at' => Carbon::now(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
            // Keep the table small.
            DB::table('fluf_sync_runs')->where('created_at', '<', Carbon::now()->subDays(60))->delete();
        } catch (\Throwable $e) {
            Log::warning('FlufSyncHealth::recordRun failed: '.self::scrub($e->getMessage()));
        }
    }

    /** Remove anything that looks like an access token / secret from text before it is stored or logged. */
    public static function scrub(string $text): string
    {
        $text = preg_replace('/(shpat|shpca|shpss|shppa)_[A-Za-z0-9]+/i', '$1_[redacted]', $text) ?? $text;
        $text = preg_replace('/(access[_-]?token|api[_-]?key|secret|password|authorization)(["\']?\s*[:=]\s*["\']?)[^\s"\',}]+/i', '$1$2[redacted]', $text) ?? $text;

        return $text;
    }
}
