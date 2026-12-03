<?php

namespace App\Console\Commands;

use App\Services\Support\ImageMasterPushJobStore;
use Illuminate\Console\Command;

/**
 * Empties the Image Master push queue (the SKUs still waiting), for example after a big bulk push or when automatic
 * pushes filled it. A push that is already running is left alone.
 */
class ImageMasterClearPushQueue extends Command
{
    protected $signature = 'image-master:clear-push-queue
        {--auto-only : Remove only the pushes that came from the Auto Push switch}
        {--dry-run : Only count, remove nothing}';

    protected $description = 'Remove the SKUs waiting in the Image Master push queue';

    public function handle(ImageMasterPushJobStore $store): int
    {
        $waiting = $store->queueList();
        $running = $store->load();
        $this->line('Running now : '.(($running['status'] ?? '') === 'running' ? ($running['sku'] ?? '?').' ('.($running['source'] ?? 'manual').')' : 'nothing'));
        $this->line('Waiting     : '.count($waiting));

        $bySource = [];
        foreach ($waiting as $job) {
            $key = ($job['source'] ?? 'manual').' / '.($job['user']['name'] ?? $job['user']['email'] ?? 'unknown user');
            $bySource[$key] = ($bySource[$key] ?? 0) + 1;
        }
        foreach ($bySource as $key => $n) {
            $this->line("  {$n} x {$key}");
        }

        if ($this->option('dry-run') || $waiting === []) {
            return self::SUCCESS;
        }

        $removed = 0;
        foreach ($waiting as $job) {
            if ($this->option('auto-only') && ($job['source'] ?? 'manual') !== 'auto') {
                continue;
            }
            if ($store->removeQueued((string) ($job['id'] ?? ''))) {
                $removed++;
            }
        }
        $this->info("Removed {$removed} waiting push(es).");

        return self::SUCCESS;
    }
}
