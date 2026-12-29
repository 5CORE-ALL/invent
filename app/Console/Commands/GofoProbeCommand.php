<?php

namespace App\Console\Commands;

use App\Services\GofoExpressService;
use Illuminate\Console\Command;

/**
 * Diagnostic for Label Studio's GOFO connection. It only READS (auth check, ZIP check, price estimates);
 * it never creates an order or buys a label.
 */
class GofoProbeCommand extends Command
{
    protected $signature = 'gofo:probe {--to=90210 : Destination ZIP} {--from=91761 : Ship-from ZIP} {--state=California} {--city=Beverly Hills}';

    protected $description = 'Test the GOFO API connection and print the raw answers for the price-estimate call';

    public function handle(GofoExpressService $api): int
    {
        if (! $api->isConfigured()) {
            $this->error('GOFO_USERNAME / GOFO_PASSWORD are empty in .env (then php artisan config:clear).');

            return self::FAILURE;
        }
        $this->info('Product code: '.$api->productCode());

        $show = function (string $title, array $res): void {
            $this->line('');
            $this->line('== '.$title);
            $this->line('code='.($res['code'] ?? '?').' http='.($res['http_status'] ?? '?').' msg="'.($res['msgEn'] ?? $res['msg'] ?? '').'"');
            $this->line('data='.mb_substr((string) json_encode($res['data'] ?? null), 0, 500));
            if (! empty($res['raw'])) {
                $this->line('raw='.$res['raw']);
            }
        };

        $to = (string) $this->option('to');
        $from = (string) $this->option('from');
        $consignee = ['consigneeCountry' => 'US', 'consigneeState' => (string) $this->option('state'), 'consigneeCity' => (string) $this->option('city'), 'consigneeCode' => $to, 'consigneeStreet' => '9876 Wilshire Blvd'];
        $shipper = ['shipperCountry' => 'US', 'shipperState' => 'California', 'shipperCity' => 'Ontario', 'shipperCode' => $from, 'shipperStreet' => '1 Warehouse Way'];
        $parcel = ['weight' => 2.5, 'weightUnit' => 'LB', 'length' => 10, 'width' => 8, 'height' => 6, 'sizeUnit' => 'IN'];

        $show('Auth + ZIP check (verifyDelivery)', $api->verifyDelivery($consignee));
        $show('A: costEstimation, consignee only (what Label Studio sent before)', $api->costEstimation(['orderConsignee' => $consignee] + $parcel));
        $show('B: costEstimation, consignee + shipper (what Label Studio sends now)', $api->costEstimation(['orderConsignee' => $consignee, 'orderShipper' => $shipper] + $parcel));
        $show('C: costEstimation, flat ZIP fields', $api->costEstimation(['consigneeCountry' => 'US', 'consigneeCode' => $to, 'shipperCode' => $from] + $parcel));
        $show('D: costEstimation, with consignee name/phone', $api->costEstimation([
            'orderConsignee' => $consignee + ['consigneeName' => 'Test Buyer', 'consigneePhone' => '3105550100'],
            'orderShipper' => $shipper + ['shipperName' => 'Warehouse', 'shipperPhone' => '3105550101'],
        ] + $parcel));
        foreach (['costEstimate', 'estimate', 'quote', 'queryFreight', 'freight'] as $name) {
            $show('E: other path /open-api/v2/order/'.$name, $api->call('POST', '/open-api/v2/order/'.$name, ['orderConsignee' => $consignee, 'orderShipper' => $shipper] + $parcel));
        }

        $this->line('');
        $this->info('Send this whole output back so the estimate call can be matched to what GOFO expects.');

        return self::SUCCESS;
    }
}
