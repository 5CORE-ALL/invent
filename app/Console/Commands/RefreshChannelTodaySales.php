<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\MonitorsCronExecution;
use App\Http\Controllers\Channels\ChannelMasterController;
use App\Models\BadgeData;
use App\Support\Badges\AllMarketplaceMasterBadgeAggregator;
use App\Services\CronMonitor\CronExecutionContext;
use App\Services\Support\ChannelTodaySalesService;
use Illuminate\Console\Command;

class RefreshChannelTodaySales extends Command
{
    use MonitorsCronExecution;

    protected $signature = 'channel:refresh-today-sales';

    protected $description = 'Refresh /all-marketplace-master Today Sales (Eastern midnight → now) and persist the snapshot';

    protected string $monitorJobName = 'Channel Refresh Today Sales';

    protected int $monitorLockTtlSeconds = 840;

    public function handle(): int
    {
        return $this->runMonitored(
            fn (CronExecutionContext $m) => $this->executeRefresh($m),
            $this->monitorJobName
        );
    }

    protected function executeRefresh(CronExecutionContext $monitor): int
    {
        $this->info('Refreshing Today Sales (America/New_York)...');

        $result = app(ChannelTodaySalesService::class)->refreshAndPersist();
        $sales = $result['sales'];
        $monitor->markLocalOnly();
        $monitor->setFetched(count($sales));
        $monitor->setExpected($result['updated'] + $result['skipped']);
        $monitor->incrementProcessed($result['updated'] + $result['skipped']);
        $monitor->incrementUpdated($result['updated']);
        $monitor->incrementSkipped($result['skipped']);

        $this->info("Eastern date: {$result['date']}");
        $this->info("Persisted {$result['updated']} channel(s); skipped {$result['skipped']}");
        $this->info('Today Sales total: $'.number_format($result['total'], 2));

        $existing = BadgeData::dataForPage('all-marketplace-master', []);
        $existing['today_sales'] = $result['total'];

        // Whole Today block (Orders, Nprft%, Groi%, NROI%, Ads%, Views) goes into
        // badges_data + badges_data_histories, same as the other badges.
        try {
            $payload = app(ChannelMasterController::class)->getAllMarketplaceMasterChannelPayload();
            // Per-channel T Orders / T Views / T CVR history (graphs on those columns).
            $this->info('T column history values saved: '.\App\Support\Marketplace\AmmColumnHistory::recordToday($payload['data'] ?? []));
            $yDay = \Carbon\Carbon::now('America/Los_Angeles')->subDay()->startOfDay();
            $this->info('Y Spend history values saved: '.\App\Support\Marketplace\AmmColumnHistory::recordYesterdaySpendFromAmm($payload['data'] ?? [], $yDay));

            $today = AllMarketplaceMasterBadgeAggregator::todayMetrics($payload['data'] ?? []);
            unset($today['today_sales']);
            // Unmeasured Today margins come back as null. Drop them (and any stale 0 an older run
            // saved) instead of storing 0.0 as if the margin were measured.
            foreach ($today as $field => $value) {
                if ($value === null) {
                    unset($existing[$field], $today[$field]);
                }
            }
            $existing = array_merge($existing, $today);

            // Projected block Orders / Ads% / Views (no other job recorded these).
            $projected = AllMarketplaceMasterBadgeAggregator::projectedMetrics($payload['data'] ?? []);
            $existing = array_merge($existing, $projected);
            $this->info(sprintf(
                'Projected badges: orders=%d, ads=%s%%, views=%d',
                $projected['p_orders'],
                $projected['p_ads_pct'],
                $projected['p_views'],
            ));

            // Others block (Rating / Reviews) — only overwrite when reviews were found.
            $reviews = AllMarketplaceMasterBadgeAggregator::reviewsMetrics($payload['data'] ?? []);
            if ($reviews['total_reviews'] > 0) {
                $existing = array_merge($existing, $reviews);
                $this->info(sprintf('Reviews badges: rating=%s, reviews=%d', $reviews['avg_rating'], $reviews['total_reviews']));
            }
            $this->info(sprintf(
                'Today badges: orders=%d, nprft=%s%%, groi=%s%%, nroi=%s%%, ads=%s%%, views=%d',
                $today['t_orders'],
                $today['t_npft_pct'] ?? 'n/a',
                $today['t_groi_pct'] ?? 'n/a',
                $today['t_nroi_pct'] ?? 'n/a',
                $today['t_ads_pct'],
                $today['t_views'],
            ));
        } catch (\Throwable $e) {
            report($e);
            $this->warn('Today block metrics not refreshed: '.$e->getMessage());
        }

        BadgeData::saveForPage('all-marketplace-master', $existing);

        return self::SUCCESS;
    }
}
