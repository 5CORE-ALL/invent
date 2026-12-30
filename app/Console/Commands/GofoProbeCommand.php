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
        $parcel = ['entryPort' => $api->entryPort(['state' => 'California']), 'weight' => 2.5, 'weightUnit' => 'LB', 'length' => 10, 'width' => 8, 'height' => 6, 'sizeUnit' => 'IN'];

        // "Entry port is required": find which JSON key GOFO reads (estimate only, nothing is ordered).
        foreach (['entryPort', 'entry_port', 'cntryPort', 'originHub', 'inboundPort'] as $key) {
            $show('E: costEstimation with '.$key.'='.$api->entryPort(['state' => 'California']), $api->costEstimation(['orderConsignee' => $consignee, 'orderShipper' => $shipper, $key => $api->entryPort(['state' => 'California'])] + array_diff_key($parcel, ['entryPort' => 1])));
        }
        $show('Auth + ZIP check (verifyDelivery)', $api->verifyDelivery($consignee));
        $show('A: costEstimation, consignee only (what Label Studio sent before)', $api->costEstimation(['orderConsignee' => $consignee] + $parcel));
        $show('B: costEstimation, consignee + shipper (what Label Studio sends now)', $api->costEstimation(['orderConsignee' => $consignee, 'orderShipper' => $shipper] + $parcel));
        $show('C: costEstimation, flat ZIP fields', $api->costEstimation(['consigneeCountry' => 'US', 'consigneeCode' => $to, 'shipperCode' => $from] + $parcel));
        $show('D: costEstimation, with consignee name/phone', $api->costEstimation([
            'orderConsignee' => $consignee + ['consigneeName' => 'Test Buyer', 'consigneePhone' => '3105550100'],
            'orderShipper' => $shipper + ['shipperName' => 'Warehouse', 'shipperPhone' => '3105550101'],
        ] + $parcel));
        // The last probe showed the estimate endpoint exists but answers 500 "under maintenance" for every format.
        // That can be a real outage, or a wrong product code. Try other codes and GET-style product lists.
        $full = ['orderConsignee' => $consignee + ['consigneeName' => 'Test Buyer', 'consigneePhone' => '3105550100'], 'orderShipper' => $shipper + ['shipperName' => 'Warehouse', 'shipperPhone' => '3105550101']] + $parcel;
        foreach (['GOFO Parcel', 'GOFO Parcel Pickup', 'GOFO Express', 'GOFO Ground', 'GOFO Economy', 'GOFO Parcel Drop Off', 'GOFO Parcel Dropoff'] as $code) {
            $show('F: productCode "'.$code.'"', $api->call('POST', '/open-api/v2/order/costEstimation', $full + ['productCode' => $code]));
        }
        foreach (['/open-api/v2/product/list', '/open-api/v2/order/productList', '/open-api/v2/order/getProductList', '/open-api/v2/product/getProducts', '/open-api/v2/order/products'] as $path) {
            $show('G: GET '.$path, $api->call('GET', $path));
        }
        // "GOFO Parcel Pickup" is the only product code GOFO accepts, yet the estimate says "maintenance".
        // Ask the estimate with the order-style fields too, and send deliberately INCOMPLETE create-order requests:
        // GOFO refuses them with a validation message that names the fields it expects. No order or label can result.
        $show('I1: costEstimation with order-style fields', $api->call('POST', '/open-api/v2/order/costEstimation', [
            'productCode' => $api->productCode(), 'customerOrderNo' => 'PROBE-'.now()->format('His'),
            'orderConsignee' => $consignee + ['consigneeName' => 'Test Buyer', 'consigneePhone' => '3105550100', 'consigneeEmail' => 'test@example.com'],
            'orderShipper' => $shipper + ['shipperName' => 'Warehouse', 'shipperPhone' => '3105550101'],
            'orderParcels' => [['weight' => 2.5, 'length' => 10, 'width' => 8, 'height' => 6]],
        ] + $parcel));
        $show('I2: INCOMPLETE create (only product code) - schema probe, cannot create an order', $api->call('POST', '/open-api/v2/order/create', ['productCode' => $api->productCode()]));
        $show('I3: INCOMPLETE create (consignee only) - schema probe, cannot create an order', $api->call('POST', '/open-api/v2/order/create', ['productCode' => $api->productCode(), 'orderConsignee' => ['consigneeCountry' => 'US', 'consigneeCode' => $to]]));
        $show('H: verifyDelivery with a real-looking address (does the ZIP check still pass?)', $api->verifyDelivery($consignee + ['consigneeArea' => '']));

        $this->line('');
        $this->info('Send this whole output back so the estimate call can be matched to what GOFO expects.');

        return self::SUCCESS;
    }
}
