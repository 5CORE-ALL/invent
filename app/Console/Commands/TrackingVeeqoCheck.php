<?php

namespace App\Console\Commands;

use App\Services\ShipmentTrackingService;
use App\Services\VeeqoApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shows what Veeqo says about tracking numbers (labels bought in Veeqo), and what the
 * Scan Pending page would store for them. Read only unless --save is given.
 *
 *   php artisan tracking:veeqo-check 9434...            one or more numbers
 *   php artisan tracking:veeqo-check --pending=20       the 20 oldest numbers still waiting for a scan
 */
class TrackingVeeqoCheck extends Command
{
    protected $signature = 'tracking:veeqo-check
        {numbers?* : Tracking numbers}
        {--pending=0 : Also take this many numbers that are still blank / Label Created / Preshipment}
        {--save : Store the Veeqo answer in carrier_tracking_statuses}';

    protected $description = 'Compare Veeqo tracking status with the stored Scan Pending status';

    public function handle(ShipmentTrackingService $tracking, VeeqoApiService $veeqo): int
    {
        if (! $veeqo->isConfigured()) {
            $this->error('VEEQO_API_KEY is not set.');

            return self::FAILURE;
        }

        $numbers = array_values(array_filter(array_map('trim', (array) $this->argument('numbers'))));
        $pending = (int) $this->option('pending');
        $stored = [];
        if (Schema::hasTable('carrier_tracking_statuses')) {
            if ($pending > 0) {
                $rows = DB::table('carrier_tracking_statuses')
                    ->where(function ($w) {
                        $w->whereNull('shipment_status')->orWhereIn('shipment_status', ['', 'InfoReceived', 'Preshipment', 'Pending', 'NotFound']);
                    })
                    ->where('carrier', 'like', '%USPS%')
                    ->orderBy('shipment_checked_at')
                    ->limit($pending)
                    ->pluck('tracking_number')
                    ->all();
                $numbers = array_values(array_unique(array_merge($numbers, $rows)));
            }
            foreach (DB::table('carrier_tracking_statuses')->whereIn('tracking_number', array_map('strval', $numbers))->get() as $r) {
                $stored[(string) $r->tracking_number] = $r;
            }
        }

        if ($numbers === []) {
            $this->warn('Give tracking numbers, or --pending=20.');

            return self::SUCCESS;
        }

        $this->info('Asking Veeqo for '.count($numbers).' number(s)...');
        $shipments = array_map(fn ($n) => ['number' => $n, 'carrier' => null], $numbers);
        $found = $tracking->trackVeeqo($shipments, 120);

        $rows = [];
        $saved = 0;
        foreach ($numbers as $n) {
            $s = $stored[$n] ?? null;
            $v = $found[$n] ?? null;
            $rows[] = [
                $n,
                $s ? (($s->shipment_status ?: '(blank)').' @ '.($s->shipment_checked_at ?: '-')) : '(not stored)',
                $v ? $v['status'] : 'NOT IN VEEQO',
                $v['detail'] ?? '',
            ];
            if ($v && $this->option('save') && Schema::hasTable('carrier_tracking_statuses')) {
                $now = now();
                DB::table('carrier_tracking_statuses')->updateOrInsert(
                    ['tracking_number' => mb_substr($n, 0, 128)],
                    [
                        'shipment_status' => $v['status'],
                        'shipment_status_detail' => mb_substr((string) $v['detail'], 0, 512),
                        'shipment_checked_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $s->created_at ?? $now,
                    ]
                );
                $saved++;
            }
        }

        $this->table(['Tracking', 'Stored now', 'Veeqo says', 'Detail'], $rows);
        $this->line('Found in Veeqo: '.count($found).' / '.count($numbers).($this->option('save') ? "; saved {$saved}" : ' (not saved, add --save)'));

        return self::SUCCESS;
    }
}
