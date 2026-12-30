<?php

namespace App\Console\Commands;

use App\Services\GofoExpressService;
use Illuminate\Console\Command;

/**
 * Prices a parcel with GOFO (and, with --buy, buys the label) using the same code Label Studio uses.
 *
 *   php artisan gofo:quote --to-zip=49120 --to-city=Niles --to-state=MI --to-street="210 Emmore St" --oz=48 --l=10 --w=8 --h=6
 *   php artisan gofo:quote ... --buy --product="GOFO Parcel Pickup"     (spends money: real label)
 */
class GofoQuoteCommand extends Command
{
    protected $signature = 'gofo:quote
        {--to-name=Test Customer} {--to-phone=} {--to-street=210 Emmore St} {--to-city=Niles} {--to-state=MI} {--to-zip=49120}
        {--oz=32 : Weight in ounces} {--l=10} {--w=8} {--h=6 : Sizes in inches} {--value=20 : Declared value USD}
        {--order= : Customer order number (buy only)} {--buy : Buy the label (real money)} {--product= : Product code to buy}';

    protected $description = 'GOFO: price a parcel and optionally buy the label (entry port ORD)';

    public function handle(GofoExpressService $api): int
    {
        if (! $api->isConfigured()) {
            $this->error('GOFO_USERNAME / GOFO_PASSWORD are not set.');

            return self::FAILURE;
        }
        $from = (array) config('services.label_studio.ship_from', []);
        $spec = [
            'from' => $from + ['name' => '', 'company' => '', 'street1' => '', 'street2' => '', 'city' => '', 'state' => '', 'zip' => '', 'country' => 'US', 'phone' => ''],
            'to' => [
                'name' => (string) $this->option('to-name'), 'phone' => (string) $this->option('to-phone'), 'email' => '',
                'street1' => (string) $this->option('to-street'), 'street2' => '', 'city' => (string) $this->option('to-city'),
                'state' => (string) $this->option('to-state'), 'zip' => (string) $this->option('to-zip'), 'country' => 'US',
            ],
            'weight_oz' => (float) $this->option('oz'), 'length' => (float) $this->option('l'), 'width' => (float) $this->option('w'), 'height' => (float) $this->option('h'),
            'value' => (float) $this->option('value'), 'order_number' => (string) $this->option('order'),
        ];

        $this->line('Entry port: '.$api->entryPort($spec['from']).' | products: '.implode(', ', $api->productCodes()));
        try {
            $quotes = $api->quoteLabel($spec);
        } catch (\Throwable $e) {
            $this->error('Quote failed: '.$e->getMessage());
            // Everything tech support needs: the exact request (no password) and GOFO's raw answer, plus the ZIP check.
            try {
                $payload = $api->buildPayload($spec, $api->productCodes()[0], false);
                $this->line('--- REQUEST  POST '.config('services.gofo.api_base').'/open-api/v2/order/costEstimation  (Basic auth user: '.config('services.gofo.username').')');
                $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                $raw = $api->call('POST', '/open-api/v2/order/costEstimation', $payload);
                $this->line('--- RESPONSE '.json_encode($raw, JSON_UNESCAPED_SLASHES));
                $verify = $api->verifyDelivery([
                    'consigneeCountry' => 'US',
                    'consigneeState' => $payload['orderConsignee']['consigneeState'],
                    'consigneeCity' => $payload['orderConsignee']['consigneeCity'],
                    'consigneeCode' => $payload['orderConsignee']['consigneeCode'],
                ]);
                $this->line('--- verifyDelivery for consignee ZIP '.$payload['orderConsignee']['consigneeCode'].': '.json_encode($verify, JSON_UNESCAPED_SLASHES));
            } catch (\Throwable $e2) {
                $this->warn('Could not print the request: '.$e2->getMessage());
            }

            return self::FAILURE;
        }
        $this->table(['Product', 'Amount', 'Currency'], array_map(static fn ($q) => [$q['product_code'], number_format($q['amount'], 2), $q['currency']], $quotes));

        if (! $this->option('buy')) {
            $this->line('Add --buy to buy the label.');

            return self::SUCCESS;
        }
        $product = (string) ($this->option('product') ?: $quotes[0]['product_code']);
        if (! $this->confirm('Buy a REAL GOFO label ('.$product.') now?')) {
            return self::SUCCESS;
        }
        try {
            $bought = $api->buyLabel($spec, $product);
        } catch (\Throwable $e) {
            $this->error('Buy failed: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Bought. Tracking/waybill: '.$bought['tracking'].' | customer order: '.$bought['customer_order_no']);
        if ($bought['label_base64']) {
            $path = storage_path('app/gofo-label-'.$bought['tracking'].'.pdf');
            file_put_contents($path, (string) base64_decode($bought['label_base64'], true));
            $this->info('Label saved: '.$path);
        } else {
            $this->warn('Order created but the label file was not ready: '.json_encode($bought['raw']['label'] ?? null));
        }

        return self::SUCCESS;
    }
}
