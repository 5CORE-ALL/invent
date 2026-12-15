<?php

namespace App\Services\Wayfair;

use App\Jobs\CheckWayfairPriceUploadStatus;
use App\Jobs\UploadWayfairPriceFile;
use App\Models\WayfairPriceUpload;
use App\Services\Support\QueueWorkerWatchdog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class WayfairPriceUploadOrchestrator
{
    public function __construct(
        private WayfairPriceFileGenerator $files,
        private WayfairPriceFileValidator $validator,
        private WayfairPriceUploadPlanner $planner,
        private WayfairUploadLogger $logger,
        private WayfairUploadSettings $settings,
    ) {}

    public function settings(): WayfairUploadSettings
    {
        return $this->settings;
    }

    /**
     * @param  array<string, float>|null  $priceMap
     */
    public function generate(bool $queue, bool $force = false, ?array $priceMap = null, string $createdBy = 'scheduler'): WayfairPriceUpload
    {
        $this->assertTable();

        $map = $priceMap ?? $this->files->priceMapFromRows($this->files->pricingRows());
        $previous = $this->lastSuccessfulSnapshot();
        $changed = $this->planner->changedSkus($map, $previous);
        $decision = $this->planner->decide(
            $map,
            $changed,
            (bool) config('wayfair_upload.only_changed', true),
            config('wayfair_upload.max_price_change_percent'),
            $previous !== null,
            $force
        );

        if ($decision['action'] === 'no_changes') {
            return $this->storeAudit(WayfairPriceUpload::NO_CHANGES, $map, $changed, null, count($map), $decision['message'], $createdBy);
        }

        if ($decision['action'] === 'empty') {
            return $this->storeAudit(WayfairPriceUpload::FAILED, $map, $changed, null, 0, $decision['message'], $createdBy);
        }

        $written = $this->files->write($decision['lines']);

        // Rows left out of the file (e.g. above MAP) are not applied on Wayfair, so they must not enter the
        // "already uploaded" snapshot; they are picked up again on the next run.
        $skippedKeys = (array) ($written['skipped_keys'] ?? []);
        if ($skippedKeys !== []) {
            $map = $this->withoutKeys($map, $previous, $skippedKeys);
            $changed = array_filter(
                $changed,
                fn ($price, $sku) => ! in_array(strtoupper((string) $sku), $skippedKeys, true),
                ARRAY_FILTER_USE_BOTH
            );
        }

        if ((int) ($written['filled'] ?? 0) === 0 && ! empty($written['skipped'])) {
            $record = $this->storeAudit(
                WayfairPriceUpload::NO_CHANGES,
                $map,
                $changed,
                $written,
                0,
                count($written['skipped']).' changed SKU(s) were left out because the new price is above Wayfair MAP. Nothing to upload.',
                $createdBy
            );
            @unlink($written['absolute_path']);
            $record->file_path = null;
            $record->save();

            return $record;
        }

        $rowCount = (int) ($written['filled'] ?? count($decision['lines']));
        $parsed = $this->files->read($written['absolute_path']);
        $errors = $this->validator->errors($parsed);
        if ($errors !== []) {
            $record = $this->storeAudit(
                WayfairPriceUpload::FAILED,
                $map,
                $changed,
                $written,
                $rowCount,
                implode(' ', $errors),
                $createdBy
            );
            $this->logger->error('Wayfair price file failed validation', [
                'upload_id' => $record->id,
                'filename' => $written['filename'],
                'error' => $record->error_message,
            ]);

            return $record;
        }

        if (! $force && $this->checksumInFlightOrSuccess($written['file_sha256'])) {
            return $this->storeAudit(
                WayfairPriceUpload::NO_CHANGES,
                $map,
                $changed,
                $written,
                $rowCount,
                'No price changes — upload skipped. This exact file was already uploaded.',
                $createdBy
            );
        }

        if ($decision['action'] === 'requires_review') {
            $record = $this->storeAudit(
                WayfairPriceUpload::REQUIRES_REVIEW,
                $map,
                $changed,
                $written,
                $rowCount,
                $decision['message'],
                $createdBy
            );
            $this->logger->info('Wayfair upload blocked for review', [
                'upload_id' => $record->id,
                'filename' => $written['filename'],
                'sku_count' => $rowCount,
                'changed_sku_count' => count($changed),
                'status' => $record->status,
            ]);

            return $record;
        }

        $record = $this->storeAudit(
            $queue ? WayfairPriceUpload::QUEUED : WayfairPriceUpload::GENERATED,
            $map,
            $changed,
            $written,
            $rowCount,
            null,
            $createdBy
        );

        $this->logger->info('Wayfair price file generated', [
            'upload_id' => $record->id,
            'filename' => $record->filename,
            'sku_count' => $record->total_rows,
            'changed_sku_count' => $record->changed_rows,
            'status' => $record->status,
            'start_time' => optional($record->generated_at)->toIso8601String(),
        ]);

        if ($queue) {
            $this->dispatchUpload($record);
        }

        return $record;
    }

    /**
     * @param  array<string, float>|null  $priceMap
     * @return array{action: string, total: int, changed: int, file_rows: int, message: string}
     */
    public function preview(?array $priceMap = null, bool $force = false): array
    {
        $this->assertTable();
        $map = $priceMap ?? $this->files->priceMapFromRows($this->files->pricingRows());
        $previous = $this->lastSuccessfulSnapshot();
        $changed = $this->planner->changedSkus($map, $previous);
        $decision = $this->planner->decide(
            $map,
            $changed,
            (bool) config('wayfair_upload.only_changed', true),
            config('wayfair_upload.max_price_change_percent'),
            $previous !== null,
            $force
        );

        return [
            'action' => $decision['action'],
            'total' => count($map),
            'changed' => count($changed),
            'file_rows' => count($decision['lines']),
            'message' => $decision['message'],
        ];
    }

    public function queueExisting(WayfairPriceUpload $upload, bool $force = false): WayfairPriceUpload
    {
        if (! $force && ! in_array($upload->status, array_merge(
            WayfairPriceUpload::manualRetryStatuses(),
            [WayfairPriceUpload::GENERATED]
        ), true)) {
            return $upload;
        }

        if ($upload->status === WayfairPriceUpload::REQUIRES_REVIEW && ! $force) {
            return $upload;
        }

        $absolute = $upload->file_path ? storage_path('app/'.$upload->file_path) : '';
        if ($absolute === '' || ! is_file($absolute)) {
            $upload->status = WayfairPriceUpload::FAILED;
            $upload->error_message = 'Generated file is missing, so it cannot be uploaded.';
            $upload->save();

            return $upload;
        }

        $errors = $this->validator->errors($this->files->read($absolute));
        if ($errors !== []) {
            $upload->status = WayfairPriceUpload::FAILED;
            $upload->error_message = implode(' ', $errors);
            $upload->save();

            return $upload;
        }

        $upload->status = WayfairPriceUpload::QUEUED;
        $upload->error_message = null;
        $upload->next_retry_at = null;
        if ($force) {
            $upload->attempts = 0;
        }
        $upload->save();
        $this->dispatchUpload($upload);

        return $upload->fresh() ?? $upload;
    }

    public function retryFailed(?int $uploadId, bool $force): int
    {
        $query = WayfairPriceUpload::query()->whereIn('status', WayfairPriceUpload::manualRetryStatuses());
        if ($uploadId) {
            $query->where('id', $uploadId);
        }
        $count = 0;
        foreach ($query->orderBy('id')->get() as $upload) {
            if ($upload->status === WayfairPriceUpload::REQUIRES_REVIEW && ! $force) {
                continue;
            }
            $this->queueExisting($upload, true);
            $count++;
        }

        return $count;
    }

    public function recoverStuck(): int
    {
        $cutoff = now()->subSeconds(max(
            (int) config('wayfair_upload.stuck_after', 300),
            config('wayfair_upload.mode') === 'browser' ? \App\Services\Wayfair\WayfairBrowserUploadService::processTimeout() + 120 : 0
        ));
        $stuck = WayfairPriceUpload::query()
            ->where('status', WayfairPriceUpload::UPLOADING)
            ->whereNotNull('upload_started_at')
            ->where('upload_started_at', '<', $cutoff)
            ->get();

        foreach ($stuck as $upload) {
            $upload->status = WayfairPriceUpload::STUCK;
            $upload->error_message = 'Upload stayed in UPLOADING longer than the configured timeout and was marked stuck so later uploads are not blocked.';
            $upload->save();
            $this->logger->error('Wayfair upload marked stuck', [
                'upload_id' => $upload->id,
                'filename' => $upload->filename,
                'status' => $upload->status,
                'attempt' => $upload->attempts,
            ]);
        }

        return $stuck->count();
    }

    /**
     * Make sure a dedicated worker is consuming the wayfair-upload queue.
     *
     * Nothing else starts it: the queue:watchdog daemon is not running on production, so jobs
     * dispatched here (and their status checks) sat unprocessed for days. Best effort only.
     */
    public function ensureWorker(): void
    {
        if (app()->runningUnitTests() || ! (bool) config('wayfair_upload.ensure_worker', true)) {
            return;
        }

        try {
            QueueWorkerWatchdog::ensureRunning((string) config('wayfair_upload.queue', 'wayfair-upload'));
        } catch (\Throwable $e) {
            $this->logger->error('Wayfair upload worker could not be started', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Only the newest queued file may upload: older queued files carry older prices and must never
     * overwrite a newer file that is waiting behind them.
     */
    public function cancelSupersededQueued(): int
    {
        $newest = WayfairPriceUpload::query()
            ->where('status', WayfairPriceUpload::QUEUED)
            ->max('id');
        if (! $newest) {
            return 0;
        }

        $older = WayfairPriceUpload::query()
            ->where('status', WayfairPriceUpload::QUEUED)
            ->where('id', '<', $newest)
            ->get();
        foreach ($older as $upload) {
            $upload->status = WayfairPriceUpload::CANCELLED;
            $upload->error_message = 'Superseded by a newer Wayfair price file (#'.$newest.'). Not uploaded.';
            $upload->processed_at = now();
            $upload->save();
        }

        return $older->count();
    }

    public function dispatchUpload(WayfairPriceUpload $upload): void
    {
        $this->cancelSupersededQueued();
        $this->ensureWorker();
        UploadWayfairPriceFile::dispatch($upload->id);
        $this->logger->info('Wayfair upload queued', [
            'upload_id' => $upload->id,
            'filename' => $upload->filename,
            'sku_count' => $upload->total_rows,
            'changed_sku_count' => $upload->changed_rows,
            'status' => WayfairPriceUpload::QUEUED,
        ]);
    }

    public function dispatchStatusCheck(WayfairPriceUpload $upload): void
    {
        $this->ensureWorker();
        CheckWayfairPriceUploadStatus::dispatch($upload->id)
            ->delay(now()->addSeconds((int) config('wayfair_upload.status_check_delay', 180)));
    }

    public function acquireDailyLock(): mixed
    {
        $lock = Cache::lock('wayfair-daily-price-upload', 600);
        if (! $lock->get()) {
            return null;
        }

        return $lock;
    }

    /**
     * Take SKUs that Wayfair did not apply back out of this upload's snapshot (restoring the previous value),
     * so the next run treats them as changed again. The caller saves the model.
     *
     * @param  array<int, string>  $skus
     */
    public function forgetSnapshotKeys(WayfairPriceUpload $upload, array $skus): void
    {
        $upper = array_values(array_filter(array_map(fn ($s) => strtoupper(trim((string) $s)), $skus)));
        if ($upper === []) {
            return;
        }
        $upload->price_snapshot = $this->withoutKeys((array) $upload->price_snapshot, $this->lastSuccessfulSnapshot(), $upper);
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  array<string, mixed>|null  $previous
     * @param  array<int, string>  $upperKeys
     * @return array<string, mixed>
     */
    private function withoutKeys(array $map, ?array $previous, array $upperKeys): array
    {
        $previousUpper = [];
        foreach ((array) $previous as $sku => $price) {
            $previousUpper[strtoupper((string) $sku)] = $price;
        }
        foreach (array_keys($map) as $sku) {
            $upper = strtoupper((string) $sku);
            if (! in_array($upper, $upperKeys, true)) {
                continue;
            }
            if (array_key_exists($upper, $previousUpper)) {
                $map[$sku] = $previousUpper[$upper];
            } else {
                unset($map[$sku]);
            }
        }

        return $map;
    }

    private function lastSuccessfulSnapshot(): ?array
    {
        $row = WayfairPriceUpload::query()
            ->where('status', WayfairPriceUpload::SUCCESS)
            ->whereNotNull('price_snapshot')
            ->latest('id')
            ->first();

        return $row ? (array) $row->price_snapshot : null;
    }

    private function checksumInFlightOrSuccess(string $checksum): bool
    {
        if ($checksum === '') {
            return false;
        }

        return WayfairPriceUpload::query()
            ->where('file_sha256', $checksum)
            ->where(function ($q) {
                $q->whereIn('status', [
                    WayfairPriceUpload::QUEUED,
                    WayfairPriceUpload::UPLOADING,
                    WayfairPriceUpload::UPLOADED,
                    WayfairPriceUpload::PROCESSING,
                    WayfairPriceUpload::SUCCESS,
                ])
                    // Imported into a Partner Home draft and waiting to be submitted: do not re-import the same file every night.
                    ->orWhere(function ($draft) {
                        $draft->where('status', WayfairPriceUpload::REQUIRES_REVIEW)->whereNotNull('uploaded_at');
                    });
            })
            ->exists();
    }

    private function storeAudit(
        string $status,
        array $snapshot,
        array $changed,
        ?array $written,
        int $totalRows,
        ?string $message,
        string $createdBy
    ): WayfairPriceUpload {
        return WayfairPriceUpload::query()->create([
            'filename' => $written['filename'] ?? null,
            'file_path' => $written['file_path'] ?? null,
            'file_type' => $written['file_type'] ?? 'csv',
            'file_sha256' => $written['file_sha256'] ?? null,
            'generated_at' => now(),
            'status' => $status,
            'total_rows' => $totalRows,
            'changed_rows' => count($changed),
            'price_snapshot' => $snapshot,
            'error_message' => $message,
            'created_by' => $createdBy,
        ]);
    }

    private function assertTable(): void
    {
        if (! Schema::hasTable('wayfair_price_uploads')) {
            throw new \RuntimeException('Run php artisan migrate so wayfair_price_uploads exists.');
        }
    }
}
