<?php

namespace App\Console\Commands;

use App\Models\Temu2Metric;
use App\Models\Temu2Pricing;
use App\Models\TemuMetric;
use App\Services\TemuShopifySalesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * SKUs listed on both /new-temuone (Temu 1) and /new-temu2 (Temu 2): is the base price the same?
 * Same base sources as the pages: Temu 1 = temu_metrics.base_price, Temu 2 = temu2_pricing sheet, else temu2_metrics.
 * Read only.
 */
class TemuCompareBasePriceCommand extends Command
{
    protected $signature = 'temu:compare-base-price
        {--diff : List the SKUs whose base price is different instead of the same}
        {--csv= : Also write the listed rows to this CSV file}';

    protected $description = 'List SKUs on both Temu 1 and Temu 2 whose base price is the same (or --diff for different)';

    public function handle(): int
    {
        $t1 = [];
        foreach (TemuMetric::query()->whereNotNull('sku')->get(['sku', 'base_price']) as $m) {
            $k = $this->key($m->sku);
            $b = (float) ($m->base_price ?? 0);
            if ($k !== '' && $b > 0 && ! isset($t1[$k])) {
                $t1[$k] = $b;
            }
        }

        $t2 = [];
        foreach (Temu2Metric::query()->whereNotNull('sku')->get(['sku', 'base_price']) as $m) {
            $k = $this->key($m->sku);
            $b = (float) ($m->base_price ?? 0);
            if ($k !== '' && $b > 0 && ! isset($t2[$k])) {
                $t2[$k] = $b;
            }
        }
        // /new-temu2 lets the temu2_pricing sheet win over the metric.
        if (Schema::hasTable((new Temu2Pricing())->getTable())) {
            $seen = [];
            foreach (Temu2Pricing::query()->get(['sku', 'base_price']) as $s) {
                $k = $this->key($s->sku);
                $b = ($s->base_price !== null && $s->base_price !== '') ? (float) $s->base_price : 0.0;
                if ($k === '' || isset($seen[$k]) || ! ($b > 0)) {
                    continue;
                }
                $seen[$k] = true;
                $t2[$k] = $b;
            }
        }

        $wantSame = ! $this->option('diff');
        $rows = [];
        $both = 0;
        foreach ($t1 as $k => $b1) {
            if (! isset($t2[$k])) {
                continue;
            }
            $both++;
            $b2 = $t2[$k];
            $same = abs($b1 - $b2) < 0.005;
            if ($same !== $wantSame) {
                continue;
            }
            $rows[] = [
                $k,
                number_format($b1, 2, '.', ''),
                number_format($b2, 2, '.', ''),
                number_format(TemuShopifySalesService::newTemuonePriceFromBase($b1), 2, '.', ''),
                number_format(TemuShopifySalesService::newTemuonePriceFromBase($b2), 2, '.', ''),
            ];
        }
        usort($rows, static fn ($a, $b) => strcmp($a[0], $b[0]));

        $headers = ['SKU', 'Temu 1 base', 'Temu 2 base', 'Temu 1 price', 'Temu 2 price'];
        $this->table($headers, $rows);
        $this->info(sprintf(
            '%d SKUs on both pages; %d have the %s base price.',
            $both,
            count($rows),
            $wantSame ? 'same' : 'different'
        ));

        $csv = trim((string) $this->option('csv'));
        if ($csv !== '') {
            $fh = fopen($csv, 'w');
            if ($fh === false) {
                $this->error('Cannot write '.$csv);

                return self::FAILURE;
            }
            fputcsv($fh, $headers);
            foreach ($rows as $r) {
                fputcsv($fh, $r);
            }
            fclose($fh);
            $this->info('Wrote '.$csv);
        }

        return self::SUCCESS;
    }

    private function key(?string $sku): string
    {
        return strtoupper(trim((string) $sku));
    }
}
