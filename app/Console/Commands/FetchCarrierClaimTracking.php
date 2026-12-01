<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use App\Services\MarketplaceManager\VeeqoShopifyFulfillmentService;
use App\Support\CustomerCareDepartments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carrier Claims: count the issues that have no tracking number and fetch it by order id.
 *
 * Sources, in order: tracking saved on /order-fulfillment, the Veeqo shipments table, the synced marketplace
 * order row. With --live it also asks Veeqo and the marketplace live. Without --apply nothing is changed.
 */
class FetchCarrierClaimTracking extends Command
{
    protected $signature = 'carrier-claims:fetch-tracking
        {--department=Carrier : Issue department to check}
        {--live : Also ask Veeqo / the marketplace live per order (slower)}
        {--seconds=240 : Time budget for --live lookups}
        {--show=40 : How many still-missing orders to list}
        {--apply : Save the tracking numbers that are found (default is a dry run)}';

    protected $description = 'Count Carrier Claims issues without tracking and fetch the tracking number by order id';

    private const ISSUES = 'dispatch_issue_issues';

    public function handle(VeeqoShopifyFulfillmentService $veeqo): int
    {
        if (! Schema::hasColumn(self::ISSUES, 'tracking_number')) {
            $this->error('dispatch_issue_issues.tracking_number is missing.');

            return 1;
        }

        $q = DB::table(self::ISSUES)->where(function ($w) {
            $w->whereNull('is_archived')->orWhere('is_archived', false);
        });
        CustomerCareDepartments::applyWhereDepartmentMatches($q, 'department', (string) $this->option('department'));
        $rows = $q->get(['id', 'order_number', 'sku', 'marketplace_1', 'tracking_number', 'issue_carrier']);

        $total = $rows->count();
        $missing = $rows->filter(fn ($r) => trim((string) $r->tracking_number) === '')->values();
        $noOrder = $missing->filter(fn ($r) => trim((string) $r->order_number) === '')->count();
        $this->line("Issues: {$total} | with tracking: ".($total - $missing->count()).' | WITHOUT tracking: '.$missing->count()." | of those, no order id: {$noOrder}");

        $key = static fn ($v): string => ltrim(mb_strtolower(trim((string) $v)), '#');
        $orders = [];
        foreach ($missing as $r) {
            $k = $key($r->order_number);
            if ($k !== '') {
                $orders[$k] = true;
            }
        }
        $spellings = [];
        foreach (array_keys($orders) as $k) {
            $spellings[] = $k;
            $spellings[] = '#'.$k;
        }

        // 1) saved on the Order Fulfillment page, 2) Veeqo shipments (non-cancelled, oldest first)
        $saved = [];
        if (Schema::hasTable('order_fulfillment_trackings')) {
            foreach (array_chunk($spellings, 500) as $chunk) {
                foreach (DB::table('order_fulfillment_trackings')->whereIn('order_id', $chunk)
                    ->whereNotNull('tracking_number')->where('tracking_number', '!=', '')->orderByDesc('id')
                    ->get(['order_id', 'tracking_number']) as $rec) {
                    $saved[$key($rec->order_id)] ??= trim((string) $rec->tracking_number);
                }
            }
        }
        $veeqoDb = [];
        if (Schema::hasTable('veeqo_billing_shipments')) {
            foreach (array_chunk($spellings, 500) as $chunk) {
                foreach (DB::table('veeqo_billing_shipments')->whereIn('order_number', $chunk)
                    ->whereNotNull('tracking_number')->where('tracking_number', '!=', '')
                    ->where(function ($w) {
                        $w->whereNull('tracking_cancelled')->orWhere('tracking_cancelled', false);
                    })->orderBy('shipment_created_at')->orderBy('id')
                    ->get(['order_number', 'tracking_number']) as $rec) {
                    $veeqoDb[$key($rec->order_number)] ??= trim((string) $rec->tracking_number);
                }
            }
        }

        $slugOf = $this->slugResolver();
        $deadline = microtime(true) + max(30, (int) $this->option('seconds'));
        $live = (bool) $this->option('live');
        $found = [];
        $by = ['fulfillment page' => 0, 'veeqo table' => 0, 'marketplace row' => 0, 'live veeqo' => 0, 'live marketplace' => 0];
        $unknownMarketplace = [];

        foreach ($missing as $r) {
            $k = $key($r->order_number);
            if ($k === '') {
                continue;
            }
            $tn = null;
            if (isset($saved[$k])) {
                $tn = $saved[$k];
                $by['fulfillment page']++;
            } elseif (isset($veeqoDb[$k])) {
                $tn = $veeqoDb[$k];
                $by['veeqo table']++;
            } else {
                $slug = $slugOf((string) $r->marketplace_1);
                if ($slug === '') {
                    $unknownMarketplace[(string) $r->marketplace_1] = true;
                }
                if ($slug !== '') {
                    try {
                        $hit = $veeqo->localMarketplaceTracking($slug, [$k, '#'.$k, trim((string) $r->order_number)]);
                        if (is_array($hit) && trim((string) ($hit['tracking'] ?? '')) !== '') {
                            $tn = trim((string) $hit['tracking']);
                            $by['marketplace row']++;
                        }
                    } catch (\Throwable $e) {
                    }
                }
                if ($tn === null && $live && microtime(true) < $deadline) {
                    try {
                        $hit = $veeqo->findVeeqoShipment([trim((string) $r->order_number)], true, (string) $r->sku, [], 3);
                        if (is_array($hit) && trim((string) ($hit['tracking'] ?? '')) !== '') {
                            $tn = trim((string) $hit['tracking']);
                            $by['live veeqo']++;
                        } elseif ($slug !== '') {
                            $hit = $veeqo->lookupLiveChannelTracking($slug, [$k, trim((string) $r->order_number)]);
                            if (is_array($hit) && trim((string) ($hit['tracking'] ?? '')) !== '') {
                                $tn = trim((string) $hit['tracking']);
                                $by['live marketplace']++;
                            }
                        }
                    } catch (\Throwable $e) {
                    }
                }
            }
            if ($tn !== null && $tn !== '') {
                $found[(int) $r->id] = $tn;
            }
        }

        $this->newLine();
        $this->info('Found by order id: '.count($found).' of '.$missing->count());
        foreach ($by as $label => $n) {
            if ($n > 0) {
                $this->line(sprintf('  %-18s %d', $label, $n));
            }
        }
        if ($unknownMarketplace !== []) {
            $this->line('  marketplace names not matched to a channel: '.implode(', ', array_map(fn ($m) => $m === '' ? '(blank)' : $m, array_keys($unknownMarketplace))));
        }

        $still = $missing->filter(fn ($r) => ! isset($found[(int) $r->id]))->values();
        $this->newLine();
        $this->warn('Still without tracking: '.$still->count().($live ? '' : ' (add --live to also ask Veeqo / the marketplace)'));
        foreach ($still->take(max(0, (int) $this->option('show'))) as $r) {
            $this->line(sprintf('  #%d | order %s | %s | %s', $r->id, trim((string) $r->order_number) ?: '(none)', trim((string) $r->marketplace_1) ?: '-', (string) $r->sku));
        }

        if (! $this->option('apply')) {
            $this->warn('Dry run: nothing saved. Add --apply to save the '.count($found).' tracking numbers found.');

            return 0;
        }
        $saved = 0;
        foreach ($found as $id => $tn) {
            $saved += DB::table(self::ISSUES)->where('id', $id)
                ->where(function ($w) {
                    $w->whereNull('tracking_number')->orWhere('tracking_number', '');
                })->update(['tracking_number' => mb_substr($tn, 0, 50), 'updated_at' => now()]);
        }
        $this->info("Saved tracking on {$saved} issue(s). Reload the Carrier & Claim page.");

        return 0;
    }

    /** Marketplace name as typed on the issue (Amazon, Best Buy, Walmart ...) to a channel slug. */
    private function slugResolver(): \Closure
    {
        $norm = static fn (string $s): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)) ?? '';
        $map = [];
        foreach (MarketplaceManagerRegistry::channels() as $c) {
            $slug = (string) ($c['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            foreach (array_merge([$slug, $c['label'] ?? '', $c['short'] ?? ''], (array) ($c['mp_channel_keys'] ?? [])) as $name) {
                $n = $norm((string) $name);
                if ($n !== '') {
                    $map[$n] ??= $slug;
                }
            }
        }

        return fn (string $name): string => $map[$norm($name)] ?? '';
    }
}
