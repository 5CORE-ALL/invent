<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\Temu2LowNroiAutoPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Temu2AutoPushLowNroi extends Command
{
    protected $signature = 'temu2:auto-push-low-nroi
        {--force : Run even when the Auto Push switch on Listing Temu 2 is off}
        {--preview : Only count what would be set to 0}
        {--list : Print every SKU below NROI 30 (with NROI%, price, and whether it is at 0 on Temu 2) and save it as a CSV; pushes nothing}
        {--if-stale= : Catch-up mode: only run when the last successful run is older than this many minutes (or never ran)}';

    protected $description = 'Listing Temu 2 Auto Push: set inventory to 0 on Temu 2 for SKUs whose NROI% (at the Temu 2 price) is below 30';

    /** A crashed run can never block the next one for longer than this (seconds). */
    private const LOCK_SECONDS = 1800;

    public function handle(Temu2LowNroiAutoPush $auto): int
    {
        @set_time_limit(0);

        if ($this->option('list')) {
            return $this->listLowSkus();
        }

        if (! $this->option('force') && ! Temu2LowNroiAutoPush::isEnabled()) {
            $this->line('Auto Push is OFF on Listing Temu 2. Nothing to do.');

            return self::SUCCESS;
        }

        $preview = (bool) $this->option('preview');

        $staleAfter = $this->option('if-stale');
        if ($staleAfter !== null && $staleAfter !== '' && ! $preview) {
            $ago = Temu2LowNroiAutoPush::minutesSinceLastOk();
            if ($ago !== null && $ago < (int) $staleAfter) {
                $this->line("Last successful run was {$ago} min ago (< {$staleAfter}). Nothing to catch up.");

                return self::SUCCESS;
            }
            $this->line($ago === null ? 'No successful run on record - running now.' : "Last successful run was {$ago} min ago - catching up.");
        }

        // Expiring lock: two runs never overlap, and a killed run frees itself after LOCK_SECONDS.
        $lock = $preview ? null : Cache::lock('temu2-low-nroi-auto-push', self::LOCK_SECONDS);
        if ($lock && ! $lock->get()) {
            $this->line('Another Auto Push run is in progress. Skipping.');

            return self::SUCCESS;
        }

        try {
            $r = $this->runWithRetry($auto, $preview);
        } catch (\Throwable $e) {
            Log::error('Temu2 low-NROI auto push crashed', ['error' => $e->getMessage()]);
            if (! $preview) {
                Temu2LowNroiAutoPush::recordRun(false, [], 'Crashed: '.$e->getMessage());
            }
            $this->error('Auto Push failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $lock?->release();
        }

        $failed = (int) ($r['failed'] ?? 0);
        $this->info(sprintf(
            'Below 30%%: %d. To set: %d, updated %d, failed %d, skipped/already 0 %d. %s',
            (int) ($r['below_30'] ?? 0),
            (int) ($r['linked'] ?? 0),
            (int) ($r['updated'] ?? 0),
            $failed,
            (int) ($r['skipped'] ?? 0),
            (string) ($r['message'] ?? '')
        ));

        if (! $preview) {
            // Only a run with no failures counts as "done"; otherwise the 10-minute catch-up retries it.
            Temu2LowNroiAutoPush::recordRun($failed === 0, $r);
            if ($failed > 0) {
                Log::warning('Temu2 low-NROI auto push: some SKUs failed', $r);
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Every SKU Auto Push holds at 0 (NROI% < 30), as a table and a CSV. Read-only. */
    private function listLowSkus(): int
    {
        $rows = [];
        $qtyBySku = [];
        try {
            foreach (\App\Models\Temu2Metric::query()->get(['sku', 'quantity']) as $m) {
                $qtyBySku[strtoupper(trim((string) $m->sku))] = $m->quantity;
            }
        } catch (\Throwable) {
        }
        foreach (Temu2LowNroiAutoPush::rowsWithNroi() as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false || ($row->nr_req ?? '') === 'NR') {
                continue;
            }
            if (! \App\Support\Marketplace\Temu2Nroi::isLow($row->nroi_percent !== null ? (float) $row->nroi_percent : null)) {
                continue;
            }
            $rows[] = [
                $sku,
                round((float) $row->nroi_percent, 1),
                $row->nroi_price !== null ? (float) $row->nroi_price : '',
                (string) ($row->nroi_price_source ?? ''),
                ! empty($row->temu2_zeroed)
                    ? 'at 0 on Temu 2'
                    : (($row->listed ?? '') === 'Listed'
                        ? 'LISTED, qty on Temu 2 = '.($qtyBySku[strtoupper($sku)] ?? '?').' (Auto Push should set 0)'
                        : 'not on Temu 2 (Missing L): nothing to zero until published'),
            ];
        }
        usort($rows, static fn ($a, $b) => strcmp($a[0], $b[0]));

        $this->table(['SKU', 'NROI %', 'Price', 'Price source', 'Status'], $rows);
        $atZero = count(array_filter($rows, static fn ($r) => $r[4] === 'at 0 on Temu 2'));
        $notOn = count(array_filter($rows, static fn ($r) => str_starts_with($r[4], 'not on Temu 2')));
        $listedNot0 = count($rows) - $atZero - $notOn;
        $this->info(sprintf(
            '%d SKU(s) below NROI 30: %d at 0 on Temu 2, %d listed but NOT at 0 (these are the ones Auto Push must fix), %d not on Temu 2 yet (Missing L).',
            count($rows),
            $atZero,
            $listedNot0,
            $notOn
        ));

        $path = storage_path('app/temu2_low_nroi_skus_'.now()->format('Ymd_His').'.csv');
        $fh = @fopen($path, 'w');
        if ($fh) {
            fputcsv($fh, ['SKU', 'NROI %', 'Price', 'Price source', 'Status']);
            foreach ($rows as $r) {
                fputcsv($fh, $r);
            }
            fclose($fh);
            $this->line('CSV saved: '.$path);
        }

        return self::SUCCESS;
    }

    /**
     * Run once; if some SKUs failed, wait a little and try again (SKUs already at 0 are skipped, so the retry only
     * resends the ones that failed).
     *
     * @return array<string, mixed>
     */
    private function runWithRetry(Temu2LowNroiAutoPush $auto, bool $preview): array
    {
        $r = $auto->run($preview);
        if ($preview) {
            return $r;
        }
        $totalUpdated = (int) ($r['updated'] ?? 0);
        for ($attempt = 1; $attempt <= 2 && (int) ($r['failed'] ?? 0) > 0; $attempt++) {
            $this->warn(sprintf('%d SKU(s) failed - retry %d/2 in 20s.', (int) $r['failed'], $attempt));
            sleep(20);
            $retry = $auto->run(false);
            $totalUpdated += (int) ($retry['updated'] ?? 0);
            $retry['updated'] = $totalUpdated;
            $r = $retry;
        }

        return $r;
    }
}
