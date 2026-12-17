<?php

namespace App\Console\Commands;

use App\Support\TrackingCarrierGuesser;
use App\Services\ShipmentTrackingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SyncShipmentTrackingStatus extends Command
{
    /**
     * tracking:sync-status
     *
     *   --limit=       Max tracking numbers this run
     *   --only-open    Skip Delivered/Expired
     *   --stale=       Skip numbers checked within the last N minutes
     *   --catch-up     Fast bulk mode for large backlogs (low sleep, import channel trackings)
     *   --repair-quota Clear statuses poisoned by prior quota errors
     */
    protected $signature = 'tracking:sync-status
        {--limit= : Max distinct tracking numbers to process this run}
        {--only-open : Skip numbers already Delivered/Expired}
        {--stale= : Skip numbers checked within the last N minutes (omit for auto ~2 passes/day)}
        {--carrier= : Optional carrier filter (USPS, UPS, FEDEX, GOFO, ...)}
        {--scan-pending : Only numbers with no status yet, Label Created / No Scan, Pending or Not Found (the Scan Pending page)}
        {--catch-up : Fast backlog mode (import channel trackings, larger batches, less sleep)}
        {--repair-quota : Reset NotFound rows that only contain quota/rate-limit error text}';

    protected $description = 'Fetch live shipment status from the tracking provider into carrier_tracking_statuses (channel trackings; no Shopify API)';

    /** Set from --scan-pending: restrict every selection to numbers still waiting for a carrier scan. */
    protected bool $scanPendingOnly = false;

    public function handle(ShipmentTrackingService $tracking): int
    {
        if (! $tracking->isConfigured()) {
            $this->error('Tracking provider not configured. Set USPS / UPS / FedEx credentials in .env.');
            Log::warning('tracking:sync-status aborted — no tracking provider configured');

            return self::FAILURE;
        }

        if (! Schema::hasTable('carrier_tracking_statuses')) {
            $this->warn('carrier_tracking_statuses table missing — run migrations.');

            return self::FAILURE;
        }

        $this->scanPendingOnly = (bool) $this->option('scan-pending');
        $catchUp = (bool) $this->option('catch-up');
        if ($catchUp || $this->option('repair-quota')) {
            // Always import channel trackings before a catch-up / repair pass.
            $imported = $this->importChannelTrackingNumbers();
            $this->info("Imported/updated {$imported} channel tracking number(s) into carrier_tracking_statuses.");
        } else {
            // Light import so new Temu/etc trackings enter the queue without full catch-up.
            $this->importChannelTrackingNumbers(800);
        }

        if ($this->option('repair-quota')) {
            $repaired = $this->repairQuotaPoisonedRows();
            $this->info("Repaired {$repaired} quota-poisoned row(s).");
        }

        $cfg = config('services.tracking');
        $batchSize = max(1, (int) ($cfg['batch_size'] ?? 40));
        $sleepMs = max(0, (int) ($cfg['sleep_ms'] ?? 400));
        if ($catchUp) {
            $batchSize = max($batchSize, 40);
            $sleepMs = min($sleepMs, 80);
        }
        // Every carrier with its own API is looked up: USPS, FedEx, UPS and GOFO (GFUS…, plus its USPS last mile).
        // GOFO / UPS were left out for a while, which kept scanned parcels on "Label Created / No Scan".
        $carrierFilter = strtoupper(trim((string) $this->option('carrier'))) ?: 'USPS,FEDEX,UPS,GOFO';
        $onlyOpen = (bool) $this->option('only-open');

        $staleMin = $this->resolveStaleMinutes($onlyOpen, $carrierFilter, $catchUp);
        $maxPerRun = $this->resolveMaxPerRun($tracking, $onlyOpen, $staleMin, $carrierFilter, $catchUp);

        $rows = $this->selectTrackingRows($maxPerRun, $carrierFilter, $staleMin);

        $total = $rows->count();
        if ($total === 0) {
            $this->info('Nothing to sync.');

            return self::SUCCESS;
        }

        $uspsLeft = $tracking->uspsRemainingThisHour();
        $this->info("Syncing {$total} tracking number(s) [carrier APIs only, stale≥{$staleMin}m, catch-up=".($catchUp ? 'yes' : 'no').", USPS remaining this hour: {$uspsLeft}]...");

        $updated = 0;
        $checked = 0;
        $skipped = 0;
        $errors = 0;
        $quotaStops = 0;
        $chunks = $rows->chunk($batchSize);
        $chunkTotal = $chunks->count();
        $chunkIndex = 0;

        foreach ($chunks as $chunk) {
            $chunkIndex++;
            $shipments = $chunk->map(fn ($r) => [
                'number' => $r->tracking_number,
                'carrier' => $r->carrier,
            ])->all();

            $this->line(sprintf(
                '  Batch %d/%d (%d number%s)…',
                $chunkIndex,
                $chunkTotal,
                count($shipments),
                count($shipments) === 1 ? '' : 's'
            ));

            try {
                $results = $tracking->track($shipments, ['veeqo_budget' => 80]);
            } catch (\Throwable $e) {
                $errors++;
                Log::error('tracking:sync-status batch failed', ['error' => $e->getMessage()]);
                $this->warn('  Batch failed: '.$e->getMessage());
                continue;
            }

            $now = now();
            $batchQuota = 0;
            $batchUpdated = 0;
            $persistByStatus = [];
            $rotateNumbers = [];

            foreach ($chunk as $r) {
                $num = (string) $r->tracking_number;
                $res = $results[$num] ?? null;
                // Carriers can key the number with different casing
                if ($res === null) {
                    foreach ($results as $k => $v) {
                        if (strcasecmp((string) $k, $num) === 0) {
                            $res = $v;
                            break;
                        }
                    }
                }
                $checked++;

                $persistable = ShipmentTrackingService::isPersistableResult($res);
                $carrierMiss = ! $persistable
                    || ((string) (is_array($res) ? ($res['status'] ?? '') : '')) === ShipmentTrackingService::STATUS_NOT_FOUND;
                // Second attempt: the carrier gave nothing usable (or only "not found"), so ask the
                // marketplace the order came from. Only a delivered / in transit status from it is used.
                $second = $carrierMiss ? $this->marketplaceSecondAttempt($num) : null;
                if ($second !== null || ! $persistable) {
                    if ($second !== null) {
                        $persistByStatus[$second['status']][] = [
                            'number' => $num,
                            'detail' => $second['detail'],
                        ];
                        $batchUpdated++;
                        if ($this->output->isVerbose()) {
                            $this->line(sprintf('      %s: %s via %s', $num, $second['status'], $second['source']));
                        }
                        continue;
                    }
                    $skipped++;
                    // "Not authorized" and "carrier has not answered yet" are not a quota.
                    // Counting them stopped the run while delivered orders were still unchecked.
                    $detail = strtolower((string) (is_array($res) ? ($res['detail'] ?? '') : ''));
                    if (str_contains($detail, 'quota')
                        || str_contains($detail, 'rate limit')
                        || str_contains($detail, 'too many')
                        || str_contains($detail, 'throttl')
                        || str_contains($detail, 'ran out')) {
                        $batchQuota++;
                    }
                    if ($this->output->isVerbose()) {
                        $this->line(sprintf(
                            '      skipped %s (%s): %s',
                            $num,
                            (string) ($r->carrier ?? '-'),
                            $res === null
                                ? 'provider returned nothing for this number'
                                : trim(($res['provider'] ?? '?').' / '.($res['status'] ?? '').' / '.($res['detail'] ?? ''))
                        ));
                    }
                    // A miss must leave the front of the queue. Otherwise the same
                    // numbers are retried forever and every other status stays stale.
                    $rotateNumbers[$num] = now();
                    continue;
                }

                $status = (string) $res['status'];
                $detail = $res['detail'] ?? null;
                $persistByStatus[$status][] = [
                    'number' => $num,
                    'detail' => $detail,
                ];
                $batchUpdated++;
            }

            foreach ($persistByStatus as $status => $items) {
                // Group identical detail strings for fewer queries.
                $byDetail = [];
                foreach ($items as $item) {
                    $d = (string) ($item['detail'] ?? '');
                    $byDetail[$d][] = $item['number'];
                }
                foreach ($byDetail as $detail => $numbers) {
                    $statusUpdate = [
                        'shipment_status' => $status,
                        'shipment_status_detail' => $detail !== '' ? $detail : null,
                        'shipment_checked_at' => $now,
                        'updated_at' => $now,
                    ];
                    $statusQuery = DB::table('carrier_tracking_statuses')
                        ->whereIn('tracking_number', $numbers);
                    // A carrier miss must not wipe In Transit / Delivered back to NotFound.
                    if ($status === ShipmentTrackingService::STATUS_NOT_FOUND) {
                        $statusQuery->where(function ($q) {
                            $q->whereNull('shipment_status')
                                ->orWhere('shipment_status', '')
                                ->orWhereIn('shipment_status', [
                                    ShipmentTrackingService::STATUS_NOT_FOUND,
                                    ShipmentTrackingService::STATUS_PENDING,
                                    ShipmentTrackingService::STATUS_INFO_RECEIVED,
                                ]);
                        });
                    }
                    $affected = $statusQuery->update($statusUpdate);
                    $updated += $affected;
                    if ($status === ShipmentTrackingService::STATUS_NOT_FOUND) {
                        DB::table('carrier_tracking_statuses')
                            ->whereIn('tracking_number', $numbers)
                            ->update([
                                'shipment_checked_at' => $now,
                                'updated_at' => $now,
                            ]);
                    }

                    // Mirror onto legacy shopify_raw_orders rows that already have this tracking#
                    // (display-only cache; no Shopify API).
                    if (Schema::hasTable('shopify_raw_orders')) {
                        try {
                            $mirror = DB::table('shopify_raw_orders')
                                ->whereIn('tracking_number', $numbers);
                            if ($status === ShipmentTrackingService::STATUS_NOT_FOUND) {
                                $mirror->where(function ($q) {
                                    $q->whereNull('shipment_status')
                                        ->orWhere('shipment_status', '')
                                        ->orWhereIn('shipment_status', [
                                            ShipmentTrackingService::STATUS_NOT_FOUND,
                                            ShipmentTrackingService::STATUS_PENDING,
                                            ShipmentTrackingService::STATUS_INFO_RECEIVED,
                                        ]);
                                });
                            }
                            $mirror->update([
                                'shipment_status' => $status,
                                'shipment_status_detail' => $detail !== '' ? $detail : null,
                                'shipment_checked_at' => $now,
                                'updated_at' => $now,
                            ]);
                        } catch (\Throwable) {
                            // ignore mirror failures
                        }
                    }
                }
            }

            foreach ($rotateNumbers as $num => $rotateAt) {
                // PHP turns an all-digit array key into an int. Compared with the text column, MySQL then
                // casts every value to a number and fails on numbers like 1Z16D0H4YW84673904.
                DB::table('carrier_tracking_statuses')
                    ->where('tracking_number', (string) $num)
                    ->update([
                        'shipment_checked_at' => $rotateAt,
                        'updated_at' => $now,
                    ]);
            }

            $this->line(sprintf(
                '    → checked %d, rows updated %d, skipped %d',
                count($shipments),
                $batchUpdated,
                max(0, count($shipments) - $batchUpdated)
            ));

            if ($batchQuota > 0 && $batchQuota >= max(1, (int) floor(count($chunk) * 0.5))) {
                $quotaStops++;
                $this->warn('  Provider quota/rate-limit hit — stopping further batches this run.');
                break;
            }

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $this->newLine();
        $this->table(['Metric', 'Count'], [
            ['Tracking numbers attempted', $checked],
            ['Rows updated', $updated],
            ['Skipped (no persist / quota)', $skipped],
            ['Batch errors', $errors],
            ['Early stop (quota)', $quotaStops],
        ]);

        Log::info('tracking:sync-status completed', [
            'checked' => $checked,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'quota_stops' => $quotaStops,
            'stale_min' => $staleMin,
            'limit' => $maxPerRun,
            'catch_up' => $catchUp,
        ]);

        return self::SUCCESS;
    }

    /**
     * Pull tracking numbers from channel order tables into carrier_tracking_statuses.
     */
    protected ?\App\Services\MarketplaceManager\ChannelOrderDeliveryStatus $channelStatus = null;

    /**
     * When the carrier gives nothing, read the order's own marketplace for a delivered / in transit status.
     *
     * @return array{status: string, detail: string, source: string}|null
     */
    protected function marketplaceSecondAttempt(string $trackingNumber): ?array
    {
        if (! Schema::hasTable('order_fulfillment_trackings')) {
            return null;
        }
        $this->channelStatus ??= tap(
            app(\App\Services\MarketplaceManager\ChannelOrderDeliveryStatus::class),
            fn ($s) => $s->setMaxLiveCalls(40)
        );

        try {
            $links = DB::table('order_fulfillment_trackings')
                ->where('tracking_number', $trackingNumber)
                ->whereNotNull('mm_slug')
                ->whereNotNull('order_id')
                ->limit(3)
                ->get(['mm_slug', 'order_id']);
        } catch (\Throwable) {
            return null;
        }

        foreach ($links as $link) {
            $found = $this->channelStatus->lookup((string) $link->mm_slug, (string) $link->order_id);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    protected function importChannelTrackingNumbers(?int $limitPerSource = null): int
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return 0;
        }

        $sources = [
            ['temu_orders', 'carrier'],
            ['temu2_orders', 'carrier'],
            ['temu3_api_orders', 'carrier'],
            ['purchasing_power_sales', 'carrier'], // may fall back to NULL carrier
            ['doba_daily_data', 'carrier_name'],
            ['shopify_raw_orders', 'tracking_company'], // legacy cache rows only — no Shopify API
            ['ebay2_daily_data', 'shipping_carrier'],
            ['ebay3_daily_data', 'shipping_carrier'],
            ['order_fulfillment_trackings', 'carrier'],
        ];

        $total = 0;
        $now = now();

        foreach ($sources as [$table, $carrierCol]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tracking_number')) {
                continue;
            }
            $hasCarrier = Schema::hasColumn($table, $carrierCol);
            try {
                $q = DB::table($table.' as src')
                    ->leftJoin('carrier_tracking_statuses as cts', 'cts.tracking_number', '=', 'src.tracking_number')
                    ->whereNull('cts.tracking_number')
                    ->whereNotNull('src.tracking_number')
                    ->where('src.tracking_number', '!=', '')
                    ->select('src.tracking_number')
                    ->selectRaw($hasCarrier
                        ? "MAX(src.{$carrierCol}) as carrier"
                        : 'NULL as carrier')
                    ->groupBy('src.tracking_number');
                if ($limitPerSource !== null) {
                    $q->limit(max(1, $limitPerSource));
                }
                $rows = $q->get();
            } catch (\Throwable $e) {
                Log::warning('tracking:sync-status import failed', [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            foreach ($rows->chunk(200) as $chunk) {
                $payload = [];
                foreach ($chunk as $r) {
                    $tn = trim((string) ($r->tracking_number ?? ''));
                    if ($tn === '' || strlen($tn) > 128) {
                        continue;
                    }
                    $carrier = trim((string) ($r->carrier ?? ''));
                    if ($carrier === '') {
                        $carrier = (string) (TrackingCarrierGuesser::labelFromNumber($tn) ?? '');
                    }
                    $payload[] = [
                        'tracking_number' => $tn,
                        'carrier' => $carrier !== '' ? mb_substr($carrier, 0, 128) : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                if ($payload === []) {
                    continue;
                }
                try {
                    DB::table('carrier_tracking_statuses')->upsert(
                        $payload,
                        ['tracking_number'],
                        ['carrier', 'updated_at']
                    );
                    $total += count($payload);
                } catch (\Throwable $e) {
                    Log::warning('tracking:sync-status upsert failed', ['error' => $e->getMessage()]);
                }
            }
        }

        $total += $this->importJsonPayloadTrackingNumbers($limitPerSource);

        return $total;
    }

    /**
     * Amazon / eBay store tracking inside JSON payloads, not a tracking_number column.
     */
    protected function importJsonPayloadTrackingNumbers(?int $limitPerSource = null): int
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return 0;
        }

        $limit = max(1, $limitPerSource ?? 2000);
        $since = now()->subDays(30);
        $now = now();
        $total = 0;

        $sources = [
            ['amazon_orders', 'raw_data', 'order_date'],
            ['ebay1_order_metrics', 'raw_payload', 'order_date'],
            ['ebay2_order_metrics', 'raw_payload', 'order_date'],
            ['ebay3_order_metrics', 'raw_payload', 'order_date'],
        ];

        foreach ($sources as [$table, $jsonCol, $dateCol]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $jsonCol)) {
                continue;
            }

            try {
                $q = DB::table($table)
                    ->select([$jsonCol])
                    ->whereNotNull($jsonCol)
                    ->where($jsonCol, '!=', '')
                    ->where($jsonCol, '!=', '[]')
                    ->where($jsonCol, '!=', '{}');
                if (Schema::hasColumn($table, $dateCol)) {
                    $q->where($dateCol, '>=', $since);
                }
                $rows = $q->orderByDesc('id')->limit($limit)->get();
            } catch (\Throwable $e) {
                Log::warning('tracking:sync-status JSON import failed', [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            $payload = [];
            $seen = [];
            foreach ($rows as $row) {
                $tn = $this->extractTrackingFromPayload($row->{$jsonCol} ?? null);
                if ($tn === null || isset($seen[$tn])) {
                    continue;
                }
                $seen[$tn] = true;
                $carrier = (string) (TrackingCarrierGuesser::labelFromNumber($tn) ?? '');
                $payload[] = [
                    'tracking_number' => mb_substr($tn, 0, 128),
                    'carrier' => $carrier !== '' ? mb_substr($carrier, 0, 128) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($payload, 200) as $chunk) {
                if ($chunk === []) {
                    continue;
                }
                try {
                    DB::table('carrier_tracking_statuses')->upsert(
                        $chunk,
                        ['tracking_number'],
                        ['carrier', 'updated_at']
                    );
                    $total += count($chunk);
                } catch (\Throwable $e) {
                    Log::warning('tracking:sync-status JSON upsert failed', [
                        'table' => $table,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $total;
    }

    protected function extractTrackingFromPayload(mixed $raw): ?string
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_string($decoded)) {
                $decoded = json_decode($decoded, true);
            }
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($raw)) {
            return null;
        }

        $keys = [
            'tracking_number', 'trackingNumber', 'TrackingNumber', 'shipmentTrackingNumber',
            'tracking', 'shipping_code', 'logistics_no', 'PackageTrackingDetails',
        ];
        $found = $this->firstTrackingInArray($raw, $keys, 0);

        return $found;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $keys
     */
    protected function firstTrackingInArray(array $data, array $keys, int $depth): ?string
    {
        if ($depth > 6) {
            return null;
        }
        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $val = $data[$key];
            if (is_scalar($val)) {
                $tn = strtoupper(preg_replace('/\s+/', '', (string) $val) ?? '');
                if ($this->looksLikeTrackingNumber($tn)) {
                    return $tn;
                }
            } elseif (is_array($val)) {
                $nested = $this->firstTrackingInArray($val, $keys, $depth + 1);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }
        foreach ($data as $val) {
            if (! is_array($val)) {
                continue;
            }
            $nested = $this->firstTrackingInArray($val, $keys, $depth + 1);
            if ($nested !== null) {
                return $nested;
            }
        }

        return null;
    }

    protected function looksLikeTrackingNumber(string $value): bool
    {
        $v = strtoupper(preg_replace('/\s+/', '', $value) ?? '');
        if ($v === '' || strlen($v) < 8 || strlen($v) > 40) {
            return false;
        }
        if (preg_match('/^1Z[A-Z0-9]{16}$/', $v) === 1) {
            return true;
        }
        if (preg_match('/^\d{12,22}$/', $v) === 1) {
            return true;
        }
        if (preg_match('/^[A-Z0-9]{10,30}$/', $v) === 1 && preg_match('/[A-Z]/', $v) === 1) {
            return true;
        }

        return false;
    }

    protected function repairQuotaPoisonedRows(): int
    {
        $n = 0;
        if (Schema::hasTable('carrier_tracking_statuses')) {
            $n += (int) DB::table('carrier_tracking_statuses')
                ->where('shipment_status', ShipmentTrackingService::STATUS_NOT_FOUND)
                ->where(function ($q) {
                    $q->where('shipment_status_detail', 'like', '%quota%')
                        ->orWhere('shipment_status_detail', 'like', '%rate limit%')
                        ->orWhere('shipment_status_detail', 'like', '%Too Many Requests%')
                        ->orWhere('shipment_status_detail', 'like', '%ran out%');
                })
                ->update([
                    'shipment_status' => null,
                    'shipment_status_detail' => null,
                    'shipment_checked_at' => null,
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('shopify_raw_orders')) {
            $n += (int) DB::table('shopify_raw_orders')
                ->where('shipment_status', ShipmentTrackingService::STATUS_NOT_FOUND)
                ->where(function ($q) {
                    $q->where('shipment_status_detail', 'like', '%quota%')
                        ->orWhere('shipment_status_detail', 'like', '%rate limit%')
                        ->orWhere('shipment_status_detail', 'like', '%Too Many Requests%')
                        ->orWhere('shipment_status_detail', 'like', '%ran out%');
                })
                ->update([
                    'shipment_status' => null,
                    'shipment_status_detail' => null,
                    'shipment_checked_at' => null,
                    'updated_at' => now(),
                ]);
        }

        return $n;
    }

    protected function resolveStaleMinutes(bool $onlyOpen, string $carrierFilter, bool $catchUp): int
    {
        $raw = $this->option('stale');
        if ($raw !== null && $raw !== '') {
            return max(0, (int) $raw);
        }
        if ($catchUp) {
            return 0;
        }

        $backlog = $this->countOpenNeedingStatus($onlyOpen, $carrierFilter);
        if ($backlog >= 100) {
            return 20 * 60;
        }

        $passes = max(1, (int) config('services.tracking.target_passes_per_day', 2));

        return (int) max(60, (int) floor((24 * 60) / $passes));
    }

    protected function resolveMaxPerRun(
        ShipmentTrackingService $tracking,
        bool $onlyOpen,
        int $staleMin,
        string $carrierFilter,
        bool $catchUp
    ): int {
        $default = $catchUp ? 2000 : (int) (config('services.tracking.max_per_run') ?? 200);
        $configured = (int) ($this->option('limit') ?: $default);
        $configured = max(1, $configured);

        if ($this->option('limit') !== null && $this->option('limit') !== '') {
            return min($configured, $catchUp ? 5000 : 500);
        }

        if ($catchUp) {
            return min($configured, 5000);
        }

        // One USPS call carries up to 35 numbers, so the hourly call budget never limits a 200 number run.
        return min($configured, 200);
    }

    protected function countOpenNeedingStatus(bool $onlyOpen, string $carrierFilter): int
    {
        if (! Schema::hasTable('carrier_tracking_statuses')) {
            return 0;
        }

        $q = DB::table('carrier_tracking_statuses')
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')
            ->where(function ($w) {
                $w->whereNull('shipment_status')
                    ->orWhere('shipment_status', '');
            });

        if ($onlyOpen) {
            $q->where(function ($w) {
                $w->whereNull('shipment_status')
                    ->orWhereNotIn('shipment_status', [
                        ShipmentTrackingService::STATUS_DELIVERED,
                        ShipmentTrackingService::STATUS_EXPIRED,
                    ]);
            });
        }
        if ($carrierFilter !== '') {
            $this->applyCarrierFilter($q, $carrierFilter);
        }

        return (int) $q->distinct()->count('tracking_number');
    }

    /**
     * Recheck open shipment statuses before never-checked numbers.
     * Otherwise In Transit and Label Created keep the first status forever.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function selectTrackingRows(int $maxPerRun, string $carrierFilter, int $staleMin)
    {
        // Most of each run rechecks shipments that already have a status.
        // Leaving them behind the never-checked backlog is why In Transit and
        // Label Created stayed on the status from the first lookup.
        $refreshLimit = min($maxPerRun, max(200, (int) floor($maxPerRun * 0.8)));
        $refreshCutoff = now()->subMinutes(max(0, $staleMin));
        $moving = [
            ShipmentTrackingService::STATUS_INFO_RECEIVED,
            ShipmentTrackingService::STATUS_PENDING,
            ShipmentTrackingService::STATUS_PRESHIPMENT,
            ShipmentTrackingService::STATUS_IN_TRANSIT,
            ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
            ShipmentTrackingService::STATUS_PICKUP,
        ];
        $refresh = $this->baseTrackingQuery($carrierFilter)
            ->whereNotNull('shipment_status')
            ->where('shipment_status', '!=', '')
            ->whereNotIn('shipment_status', [
                ShipmentTrackingService::STATUS_DELIVERED,
                ShipmentTrackingService::STATUS_LOST,
                ShipmentTrackingService::STATUS_CANCELLED,
                ShipmentTrackingService::STATUS_EXPIRED,
            ])
            ->where(function ($q) use ($refreshCutoff) {
                $q->whereNull('shipment_checked_at')
                    ->orWhere('shipment_checked_at', '<', $refreshCutoff);
            })
            ->select(
                'tracking_number',
                DB::raw('MAX(carrier) as carrier'),
                DB::raw('0 as needs_status')
            )
            ->groupBy('tracking_number')
            ->orderByRaw(
                'MAX(CASE WHEN shipment_status IN ('
                .implode(',', array_map(fn (string $s) => "'".$s."'", $moving))
                .') THEN 0 ELSE 1 END) ASC'
            )
            ->orderByRaw('MAX(shipment_checked_at) IS NULL DESC, MAX(shipment_checked_at) ASC')
            ->limit($refreshLimit)
            ->get();

        $restLimit = $maxPerRun - $refresh->count();
        if ($restLimit <= 0) {
            return $refresh;
        }

        $exclude = $refresh->pluck('tracking_number')->filter()->values()->all();
        $rest = $this->baseTrackingQuery($carrierFilter)
            ->where(function ($q) {
                $q->whereNull('shipment_status')
                    ->orWhere('shipment_status', '');
            })
            ->where(function ($q) use ($refreshCutoff) {
                $q->whereNull('shipment_checked_at')
                    ->orWhere('shipment_checked_at', '<', $refreshCutoff);
            });
        if ($exclude !== []) {
            $rest->whereNotIn('tracking_number', $exclude);
        }
        $restRows = $rest->select(
            'tracking_number',
            DB::raw('MAX(carrier) as carrier'),
            DB::raw('1 as needs_status')
        )
            ->groupBy('tracking_number')
            ->orderByRaw('MAX(shipment_checked_at) IS NULL DESC, MAX(shipment_checked_at) ASC')
            ->limit($restLimit)
            ->get();

        return $refresh->concat($restRows)->values();
    }

    protected function baseTrackingQuery(string $carrierFilter)
    {
        $query = DB::table('carrier_tracking_statuses')
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')
            ->where(function ($q) {
                $q->whereNull('shipment_status_detail')
                    ->orWhere('shipment_status_detail', '!=', ShipmentTrackingService::DETAIL_MANUAL_BLANK);
            });

        if ($this->scanPendingOnly) {
            $query->where(function ($q) {
                $q->whereNull('shipment_status')
                    ->orWhere('shipment_status', '')
                    ->orWhereIn('shipment_status', [
                        ShipmentTrackingService::STATUS_INFO_RECEIVED,
                        ShipmentTrackingService::STATUS_PENDING,
                        ShipmentTrackingService::STATUS_PRESHIPMENT,
                        ShipmentTrackingService::STATUS_NOT_FOUND,
                    ]);
            });
        }

        if ($carrierFilter !== '') {
            $this->applyCarrierFilter($query, $carrierFilter);
        }

        return $query;
    }

    protected function applyCarrierFilter($query, string $carrierFilter): void
    {
        if (str_contains($carrierFilter, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $carrierFilter))));
            $query->where(function ($outer) use ($parts) {
                foreach ($parts as $part) {
                    $outer->orWhere(function ($inner) use ($part) {
                        $this->applyCarrierFilter($inner, $part);
                    });
                }
            });

            return;
        }

        if ($carrierFilter === 'UPS') {
            $query->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['UPS%'])
                    ->orWhere('tracking_number', 'like', '1Z%');
            });
        } elseif ($carrierFilter === 'USPS') {
            $query->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['%USPS%'])
                    ->orWhereRaw('tracking_number REGEXP ?', ['^9[0-9]{15,25}$']);
            });
        } elseif ($carrierFilter === 'GOFO') {
            $query->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['%GOFO%'])
                    ->orWhereRaw('tracking_number REGEXP ?', ['^GF[A-Za-z0-9]{6,}$']);
            });
        } elseif ($carrierFilter === 'FEDEX') {
            $query->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['%FEDEX%'])
                    ->orWhereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['%FEDERAL EXPRESS%'])
                    ->orWhereRaw('tracking_number REGEXP ?', ['^[0-9]{12}$'])
                    ->orWhereRaw('tracking_number REGEXP ?', ['^96[0-9]{13}$']);
            });
        } else {
            $query->whereRaw("UPPER(TRIM(COALESCE(carrier, ''))) LIKE ?", ['%'.$carrierFilter.'%']);
        }
    }
}
