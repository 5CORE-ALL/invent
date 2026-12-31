<?php

namespace App\Console\Commands;

use App\Services\Shipping\ShippingRateAggregator;
use Illuminate\Console\Command;

/**
 * Time every shipping API on one sample parcel, to see which one is slow or failing:
 *   php artisan label-studio:probe --zip=10001 --oz=32
 */
class LabelStudioProbeCommand extends Command
{
    protected $signature = 'label-studio:probe {--zip=10001} {--state=NY} {--city=New York} {--oz=32} {--l=10} {--w=8} {--h=6} {--allocation=0}';

    protected $description = 'Time each connected shipping API on a sample parcel';

    public function handle(ShippingRateAggregator $aggregator): int
    {
        $spec = $aggregator->normalize([
            'to' => ['name' => 'Test Customer', 'street1' => '1 Main St', 'city' => (string) $this->option('city'), 'state' => (string) $this->option('state'), 'zip' => (string) $this->option('zip'), 'country' => 'US', 'residential' => true],
            'weight_oz' => (float) $this->option('oz'), 'length' => (float) $this->option('l'), 'width' => (float) $this->option('w'), 'height' => (float) $this->option('h'),
            'allocation_id' => (int) $this->option('allocation'),
        ]);
        foreach ($aggregator->validate($spec) as $problem) {
            $this->error($problem);
        }
        $this->line('Ship from ZIP '.($spec['from']['zip'] ?: '(missing)').' -> '.$spec['to']['zip'].', '.$spec['weight_oz'].' oz');
        foreach ($aggregator->providers() as $p) {
            if (! $p->isConfigured()) {
                $this->line(str_pad($p->label(), 14).' not connected');

                continue;
            }
            $t = microtime(true);
            try {
                $rates = $p->quote($spec);
                $ms = (int) round((microtime(true) - $t) * 1000);
                $min = $rates === [] ? '-' : '$'.number_format(min(array_map(static fn ($r) => (float) $r['amount'], $rates)), 2);
                $this->info(str_pad($p->label(), 14).str_pad($ms.' ms', 11).count($rates).' rates, lowest '.$min);
            } catch (\Throwable $e) {
                $ms = (int) round((microtime(true) - $t) * 1000);
                $this->warn(str_pad($p->label(), 14).str_pad($ms.' ms', 11).'FAILED: '.mb_substr($e->getMessage(), 0, 200));
            }
        }

        return self::SUCCESS;
    }
}
