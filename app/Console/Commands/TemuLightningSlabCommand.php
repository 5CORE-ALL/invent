<?php

namespace App\Console\Commands;

use App\Services\TemuLightningSlabService;
use Illuminate\Console\Command;

/**
 * Temu 1 / 2 / 3: enroll the Dil-slab SKUs in the next Lightning deal that has not started ("Save & Apply" on /promotions).
 */
class TemuLightningSlabCommand extends Command
{
    protected $signature = 'temu:lightning-slab
        {channel : temu, temu2 or temu3}
        {--dry-run : Compute only. Nothing is sent to Temu}
        {--activity= : Only this Lightning deal id (default: every deal that has not started and has enrollable goods, earliest first)}
        {--limit= : Enroll only the first N eligible goods (testing)}';

    protected $description = 'Enroll the SKUs whose Dil slab has a discount in a Temu Lightning deal, at the slab % off their Temu price.';

    public function handle(TemuLightningSlabService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = strtolower(trim((string) $this->argument('channel')));
        if (! TemuLightningSlabService::isSupported($channel)) {
            $this->error('channel must be temu, temu2 or temu3');

            return self::FAILURE;
        }
        $limit = $this->option('limit') !== null && $this->option('limit') !== '' ? (int) $this->option('limit') : null;
        $activity = $this->option('activity') !== null && $this->option('activity') !== '' ? (string) $this->option('activity') : null;

        $stats = $service->run($channel, (bool) $this->option('dry-run'), $activity, $limit, fn (string $m) => $this->line($m));
        foreach ($stats['skip_reasons'] as $why => $n) {
            $this->line('  skipped: '.$n.' × '.$why);
        }
        $rc = $stats['reconcile'];
        $this->line(sprintf('  earlier enrollments: %d need withdrawal, %d eligible again, %d slab changed, %d deals ended',
            $rc['needs_withdrawal'], $rc['eligible_again'], $rc['slab_changed'], $rc['ended']));
        foreach (array_slice($rc['needs_withdrawal_goods'], 0, 15) as $g) {
            $this->warn('  · withdraw in Seller Center: '.$g);
        }
        foreach (array_slice($stats['errors'], 0, 15) as $err) {
            $this->warn('  · '.$err);
        }

        return $stats['failed'] > 0 && $stats['enrolled'] === 0 ? self::FAILURE : self::SUCCESS;
    }
}
