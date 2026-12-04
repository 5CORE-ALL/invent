<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\LqsMasterController;
use App\Services\Lqs\LqsMarketplacePageService;
use App\Support\Lqs\LqsMarketplaceCatalog;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * The LQS graphs plot one row per day from lqs_amz_history / lqs_marketplace_history, but those rows
 * were only written when somebody opened a page. Pages nobody opens had 1-2 points, so their graphs
 * were empty. This writes today's row for every LQS page (same code the pages run).
 */
class SnapshotLqsHistory extends Command
{
    protected $signature = 'lqs:snapshot {--only= : Comma separated slugs, e.g. amz,shopify}';

    protected $description = 'Write today\'s LQS history row for every LQS page so the LQS graphs have one point per day.';

    public function handle(LqsMarketplacePageService $service): int
    {
        $only = collect(explode(',', (string) $this->option('only')))
            ->map(fn ($s) => strtolower(trim($s)))
            ->filter()
            ->values();
        $want = fn (string $slug): bool => $only->isEmpty() || $only->contains($slug);

        $failed = 0;

        if ($want('amz')) {
            try {
                $response = app(LqsMasterController::class)->getLqsAmzData(Request::create('/lqs-amz-data', 'GET'));
                $count = count((array) ($response->getData(true)['data'] ?? []));
                $this->line("amz: {$count} rows");
            } catch (\Throwable $e) {
                $failed++;
                $this->error('amz: '.$e->getMessage());
            }
        }

        foreach (LqsMarketplaceCatalog::slugs() as $slug) {
            if (! $want($slug)) {
                continue;
            }
            try {
                $rows = $service->tableRows($slug);
                $this->line("{$slug}: ".count($rows).' rows');
            } catch (\Throwable $e) {
                $failed++;
                $this->error("{$slug}: ".$e->getMessage());
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
