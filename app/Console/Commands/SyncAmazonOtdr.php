<?php

namespace App\Console\Commands;

use App\Models\AmazonOtdrSnapshot;
use App\Services\AmazonOtdrReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncAmazonOtdr extends Command
{
    protected $signature = 'amazon:sync-otdr';

    protected $description = "Save today's official Amazon On-Time Delivery Rate from the Account Health report";

    public function handle(AmazonOtdrReportService $service): int
    {
        try {
            $data = $service->fetch();
            $snapshot = AmazonOtdrSnapshot::query()->updateOrCreate(
                [
                    'marketplace_id' => $data['marketplace_id'],
                    // Amazon's day is Pacific. A second run on the same day replaces the first.
                    'snapshot_date' => now('America/Los_Angeles')->startOfDay(),
                ],
                $data
            );
        } catch (\Throwable $e) {
            Log::error('amazon:sync-otdr failed', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($snapshot->unit_rate !== null
            ? sprintf('OTDR %.2f%% (%d of %d units on time).', $snapshot->unit_rate * 100, $snapshot->unit_on_time_count, $snapshot->unit_total_count)
            : sprintf('OTDR by shipment %.2f%%. Amazon sent no unit figure.', $snapshot->shipment_rate * 100));

        return self::SUCCESS;
    }
}
