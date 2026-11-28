<?php

namespace App\Console\Commands;

use App\Services\DobaSlabPromoService;
use Illuminate\Console\Command;

/**
 * Doba Dil vs PRMT slab → per-SPU Doba sale. Without --apply only PRMT% is saved. --dry-run changes nothing.
 * A Doba sale runs 30–180 days and cannot be changed once started, so --apply is deliberate.
 */
class DobaSlabPromoCommand extends Command
{
    protected $signature = 'promo:doba-slab
        {--dry-run : Compute only. Nothing is saved or sent to Doba}
        {--apply : Also create the Doba sales (30+ days, cannot be changed once started)}
        {--days=30 : Sale length in days (30–180)}
        {--limit= : Only the first N SPUs (testing)}
        {--spu= : Only this Doba spuId (testing)}';

    protected $description = 'Doba: SPU Dil → shared PRMT% slab → saved PRMT% and (with --apply) a Doba sale for SPUs that have none.';

    public function handle(DobaSlabPromoService $service): int
    {
        @ini_set('max_execution_time', '0');
        $stats = $service->run(
            (bool) $this->option('dry-run'),
            (bool) $this->option('apply'),
            (int) $this->option('days'),
            $this->option('limit') !== null && $this->option('limit') !== '' ? (int) $this->option('limit') : null,
            $this->option('spu') ? (string) $this->option('spu') : null,
            fn (string $msg) => $this->line($msg)
        );
        if ($stats['by_pct'] !== []) {
            ksort($stats['by_pct']);
            foreach ($stats['by_pct'] as $pct => $n) {
                $this->line("  {$pct}% → {$n} SPUs");
            }
            $this->line('  items in those sales: '.$stats['items_in_sales']);
        }
        foreach ($stats['plan'] as $p) {
            $this->line(sprintf('  SPU %s  Dil %s%%  → %s%% off  (%d items)', $p['spu'], $p['dil'], $p['pct'], $p['items']));
        }
        foreach (array_slice($stats['errors'], 0, 10) as $err) {
            $this->warn('  · '.$err);
        }

        return ($stats['errors'] !== [] && $stats['created'] === 0 && $stats['prmt_skus_saved'] === 0) ? self::FAILURE : self::SUCCESS;
    }
}
