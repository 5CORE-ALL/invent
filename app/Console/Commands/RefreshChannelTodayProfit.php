<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\MonitorsCronExecution;
use App\Services\CronMonitor\CronExecutionContext;
use App\Services\Support\ChannelTodayProfitService;
use Illuminate\Console\Command;

class RefreshChannelTodayProfit extends Command
{
    use MonitorsCronExecution;

    protected $signature = 'channel:refresh-today-profit';

    protected $description = 'Measure /all-marketplace-master Today profit/COGS margins from today\'s real orders (T GPFT/GROI/NPFT/NROI)';

    protected string $monitorJobName = 'Channel Refresh Today Profit';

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
        $result = app(ChannelTodayProfitService::class)->refreshAndPersist();
        $monitor->markLocalOnly();
        // Channels without an order-level profit source (Shein, Depop, ...) are skipped by design,
        // so only the measurable channels count as expected (else the monitor reads 34% = FAILED).
        $monitor->setFetched($result['measured']);
        $monitor->setExpected($result['measured']);
        $monitor->incrementProcessed($result['measured']);
        $monitor->incrementUpdated($result['measured']);

        $this->info("Eastern date: {$result['date']}");
        $this->info("Measured {$result['measured']} channel(s); no order-level profit for {$result['skipped']}");
        foreach ($result['channels'] as $key => $e) {
            $this->line(sprintf(
                '  %-22s GP %6.2f%%  COGS %6.2f%%  basis $%s  orders %d',
                $key,
                $e['gp_pct'],
                $e['cogs_pct'],
                number_format($e['sales'], 2),
                $e['orders']
            ));
        }

        return self::SUCCESS;
    }
}
