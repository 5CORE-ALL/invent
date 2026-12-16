<?php

namespace App\Console\Commands;

use App\Models\WayfairInventorySync;
use App\Services\Wayfair\Inventory\WayfairInventoryExportReader;
use App\Services\Wayfair\Inventory\WayfairInventoryExportService;
use App\Services\Wayfair\Inventory\WayfairInventoryVerifier;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class WayfairInventoryVerify extends Command
{
    protected $signature = 'wayfair:inventory-verify
                            {--file= : Use this already-downloaded Partner Home "All Inventory" CSV instead of downloading one}
                            {--download : With --dry-run, download a fresh export instead of using the newest stored one}
                            {--dry-run : Compare and print only. Writes nothing (no audit rows, no markers) and calls no Wayfair API}
                            {--scheduled : Run only when WAYFAIR_INVENTORY_VERIFY_ENABLED is on}
                            {--sku=* : Only these SKUs}
                            {--only= : Only rows with this status (match, mismatch, missing_on_wayfair, not_in_laravel, no_target)}
                            {--limit=50 : Rows to print (0 = all)}
                            {--no-mark : Record the run but do not mark any row as Wayfair-confirmed}';

    protected $description = 'Read-only: compare Laravel target inventory with the Wayfair Partner Home Inventory Export and audit the result';

    public function handle(WayfairInventoryExportService $exports, WayfairInventoryExportReader $reader, WayfairInventoryVerifier $verifier): int
    {
        if ($this->option('scheduled') && ! config('wayfair_inventory.verify.enabled')) {
            $this->info('Wayfair inventory verification is off (WAYFAIR_INVENTORY_VERIFY_ENABLED).');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        if (! $dry && (! Schema::hasTable('wayfair_inventory_syncs') || ! Schema::hasTable('wayfair_inventory_sync_items'))) {
            $this->error('Run php artisan migrate first: the wayfair_inventory_syncs tables are missing.');

            return self::FAILURE;
        }

        $lock = Cache::lock('wayfair-inventory-verify', 1200);
        if (! $lock->get()) {
            $this->warn('Another Wayfair inventory verification is already running.');

            return self::SUCCESS;
        }

        try {
            return $this->verify($exports, $reader, $verifier, $dry);
        } finally {
            $lock->release();
        }
    }

    private function verify(WayfairInventoryExportService $exports, WayfairInventoryExportReader $reader, WayfairInventoryVerifier $verifier, bool $dry): int
    {
        $maxAgeHours = (int) config('wayfair_inventory.verify.max_export_age_hours', 36);
        $path = (string) $this->option('file');
        $trigger = $this->option('scheduled') ? 'scheduled' : 'manual';

        if ($path === '' && $dry && ! $this->option('download')) {
            $stored = $exports->latestStored();
            if ($stored && filemtime($stored) >= time() - $maxAgeHours * 3600) {
                $path = $stored;
                $this->info('Dry run: using the stored export '.basename($stored).' (add --download for a fresh one).');
            }
        }
        if ($path === '') {
            $this->info('Downloading the Partner Home "All Inventory" export (read only)...');
            $download = $exports->download();
            if (! $download['success']) {
                $this->error($download['message']);
                $this->recordAbort($dry, $trigger, '', $download['message']);

                return self::FAILURE;
            }
            $path = (string) $download['path'];
            $this->info('Saved '.$path);
        }

        $downloadedAt = is_file($path) ? Carbon::createFromTimestamp((int) filemtime($path)) : null;
        $fresh = $downloadedAt && $downloadedAt->gte(now()->subHours($maxAgeHours));

        $export = $reader->read($path);
        if ($export['errors'] !== []) {
            $message = implode(' ', $export['errors']);
            $this->error($message);
            $this->recordAbort($dry, $trigger, $path, $message, $downloadedAt);

            return self::FAILURE;
        }
        $minRows = (int) config('wayfair_inventory.verify.min_rows', 100);
        if (count($export['rows']) < $minRows) {
            $message = 'Export has only '.count($export['rows']).' products (minimum '.$minRows.'). Nothing was compared or marked.';
            $this->error($message);
            $this->recordAbort($dry, $trigger, $path, $message, $downloadedAt);

            return self::FAILURE;
        }

        $skus = array_values(array_filter((array) $this->option('sku')));
        $analysis = $verifier->analyze($export['rows'], $skus ?: null);
        $t = $analysis['totals'];

        if (! $skus) {
            $inExport = $t['matched'] + $t['mismatch'] + $t['no_target'] + $t['unmatched'];
            $coverage = $inExport > 0 ? (($inExport - $t['unmatched']) / $inExport) * 100 : 0;
            $minCoverage = (float) config('wayfair_inventory.verify.min_coverage_percent', 40);
            if ($coverage < $minCoverage) {
                $message = sprintf('Only %.0f%% of the exported products exist in Laravel (minimum %.0f%%). The file looks wrong; nothing was marked.', $coverage, $minCoverage);
                $this->error($message);
                $this->recordAbort($dry, $trigger, $path, $message, $downloadedAt);

                return self::FAILURE;
            }
        }

        $this->summary($t, count($export['rows']));
        $this->printTable($analysis['items']);

        if ($dry) {
            $this->warn('Dry run: nothing was written, no Wayfair API was called and no inventory was changed.');

            return self::SUCCESS;
        }

        $markVerified = ! $this->option('no-mark') && $fresh && ! $skus;
        if (! $fresh) {
            $this->warn('The export is older than '.$maxAgeHours.'h: rows are not marked Wayfair-confirmed.');
        }
        $run = $verifier->persist($analysis, $trigger, $path, $downloadedAt, $markVerified);
        $this->info('Run #'.$run->id.': '.$run->message);

        $this->prune();

        return self::SUCCESS;
    }

    /** @param  array<string, int>  $t */
    private function summary(array $t, int $exportRows): void
    {
        $this->newLine();
        $this->table(['Wayfair export products', 'Compared', 'Match', 'Mismatch', 'Not on Wayfair', 'Wayfair-only', 'No target', 'Export confirms stored qty'], [[
            $exportRows, $t['sku_count'], $t['matched'], $t['mismatch'], $t['missing'], $t['unmatched'], $t['no_target'], $t['verified'],
        ]]);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function printTable(array $items): void
    {
        $only = trim((string) $this->option('only'));
        $rows = array_values(array_filter($items, fn ($i) => $only !== '' ? $i['status'] === $only : $i['status'] !== WayfairInventoryVerifier::STATUS_MATCH && $i['status'] !== WayfairInventoryVerifier::STATUS_MISSING));
        $reasons = [];
        foreach ($items as $i) {
            $reasons[$i['status'].' / '.$i['reason']] = ($reasons[$i['status'].' / '.$i['reason']] ?? 0) + 1;
        }
        arsort($reasons);
        $this->table(['Status / reason', 'SKUs'], array_map(fn ($k, $v) => [$k, $v], array_keys($reasons), $reasons));

        $limit = (int) $this->option('limit');
        $shown = $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
        $this->table(
            ['SKU', 'Stored qty', 'Wayfair In Stock', 'Wayfair Available', 'Target qty', 'Status', 'Reason'],
            array_map(fn ($i) => [
                $i['sku'], $i['stored_qty'] ?? '-', $i['wf_in_stock'] ?? '-', $i['wf_available'] ?? '-', $i['target_qty'] ?? '-', $i['status'], $i['reason'],
            ], $shown)
        );
        if (count($rows) > count($shown)) {
            $this->line('... '.(count($rows) - count($shown)).' more (use --limit=0, or --only=<status>).');
        }
    }

    private function recordAbort(bool $dry, string $trigger, string $path, string $message, ?Carbon $downloadedAt = null): void
    {
        if ($dry || ! Schema::hasTable('wayfair_inventory_syncs')) {
            return;
        }
        WayfairInventorySync::query()->create([
            'type' => WayfairInventorySync::TYPE_VERIFY,
            'trigger' => $trigger,
            'status' => 'aborted',
            'source_file' => $path !== '' ? basename($path) : null,
            'export_downloaded_at' => $downloadedAt,
            'message' => mb_substr($message, 0, 1000),
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    private function prune(): void
    {
        $days = (int) config('wayfair_inventory.verify.retention_days', 90);
        if ($days > 0) {
            // Items go with their run (cascade).
            WayfairInventorySync::query()->where('started_at', '<', now()->subDays($days))->delete();
        }
    }
}
