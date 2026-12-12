<?php

namespace App\Console\Commands;

use App\Services\Veeqo\GoShippoLabelSync;
use App\Services\Veeqo\LabelSourceSpendSync;
use App\Services\Veeqo\ShipStationLabelSync;
use App\Services\Veeqo\VeeqoBillingSync;
use Illuminate\Console\Command;

class SyncVeeqoBillingCommand extends Command
{
    protected $signature = 'veeqo:sync-billing
        {--backfill : Pull every order created in the last --days days (resumes where it stopped)}
        {--days=365 : How far back the backfill goes}
        {--fresh : Start the backfill again from page 1}
        {--max-pages= : Stop after this many pages (backfill only)}';

    protected $description = 'Copy Veeqo shipment label charges into veeqo_billing_shipments (Veeqo Billing page)';

    public function handle(VeeqoBillingSync $sync): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $log = fn (string $line) => $this->line($line);
        $this->syncOtherSources($log);

        if ($this->option('backfill')) {
            $max = $this->option('max-pages');
            $result = $sync->backfill(
                max(1, (int) $this->option('days')),
                ! $this->option('fresh'),
                is_numeric($max) ? (int) $max : null,
                $log
            );
        } else {
            $result = $sync->incremental(null, $log);
        }

        $this->{$result['done'] ? 'info' : 'warn'}($result['message']);

        return $result['done'] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  callable(string): void  $log
     */
    private function syncOtherSources(callable $log): void
    {
        $local = app(LabelSourceSpendSync::class)->syncLocal();
        $log('Shopify '.$local['shopify'].', GoShippo CSV '.$local['goshippo'].', 4Seller '.$local['fourseller']);

        $shipstation = app(ShipStationLabelSync::class);
        $log($shipstation->isConfigured()
            ? 'ShipStation '.$shipstation->sync().' labels'
            : 'ShipStation skipped (SHIPSTATION_API_KEY is not set)');

        $goshippo = app(GoShippoLabelSync::class);
        $log($goshippo->isConfigured()
            ? 'GoShippo API '.$goshippo->sync().' labels'
            : 'GoShippo API skipped (GOSHIPPO_API_TOKEN is not set)');
    }
}
