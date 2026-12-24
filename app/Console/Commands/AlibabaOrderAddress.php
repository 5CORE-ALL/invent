<?php

namespace App\Console\Commands;

use App\Models\AlibabaOrderMetric;
use App\Services\AlibabaApiService;
use App\Services\MarketplaceManager\AlibabaDetailFormatter;
use App\Services\MarketplaceManager\AlibabaOrderDetailService;
use App\Services\MarketplaceManager\AlibabaOrderPushService;
use Illuminate\Console\Command;

class AlibabaOrderAddress extends Command
{
    protected $signature = 'alibaba:order-address
                            {order_id? : Alibaba order id (omit to work on the most recent imported orders)}
                            {--live : Re-fetch the order from Alibaba first and probe the address/decrypt endpoints}
                            {--sync : Write the buyer name + shipping address onto the Shopify order}
                            {--limit=40 : Orders to process when no order_id is given}';

    protected $description = 'Show what Alibaba returns for buyer name / shipping address, and push it to the Shopify order.';

    public function handle(
        AlibabaOrderDetailService $detailService,
        AlibabaDetailFormatter $formatter,
        AlibabaOrderPushService $push,
        AlibabaApiService $api
    ): int {
        $orderId = trim((string) $this->argument('order_id'));

        if ($orderId === '') {
            if (! $this->option('sync')) {
                $this->error('Give an order id, or use --sync to fix the most recent imported orders.');

                return self::FAILURE;
            }
            $result = $push->syncPendingAddressesToShopify((int) $this->option('limit'));
            foreach ($result['details'] ?? [] as $line) {
                $this->line('  '.$line);
            }
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $line = AlibabaOrderMetric::query()->where('order_id', $orderId)->orderBy('id')->first();
        if (! $line) {
            $this->error("Order {$orderId} is not in alibaba_order_metrics.");

            return self::FAILURE;
        }

        if ($this->option('live')) {
            $this->info('Fetching order from Alibaba ...');
            $fetched = $detailService->fetchAndPersistOrderDetail($orderId);
            $this->line($fetched['success'] ? 'Fetched and stored.' : 'Fetch failed: '.($fetched['message'] ?? '?'));
            $line->refresh();

            $this->newLine();
            $this->info('Address / decrypt endpoint probes:');
            foreach ([
                ['/alibaba/order/decrypt', ['e_trade_id' => $orderId]],
                ['/alibaba/order/address/get', ['e_trade_id' => $orderId]],
                ['/alibaba/order/receiver/get', ['e_trade_id' => $orderId]],
                ['/alibaba/order/get', ['e_trade_id' => $orderId]],
            ] as [$method, $params]) {
                $res = $api->callRestGateway($method, $params);
                $this->line(sprintf(
                    '  %-34s %s  %s',
                    $method,
                    ! empty($res['success']) ? 'OK  ' : 'FAIL',
                    mb_substr((string) ($res['message'] ?? ''), 0, 140)
                ));
            }
        }

        $root = $detailService->resolveOrderRoot($line);
        if ($root === []) {
            $this->error('No stored Alibaba order payload.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Top-level keys in the Alibaba order: '.implode(', ', array_keys($root)));

        $this->newLine();
        $this->info('Buyer / address related fields Alibaba sent:');
        $found = 0;
        $skipTop = ['order_products', 'child_order_list', 'product_list', 'fund_sources', 'logistic_info_list', 'logistics_info_list'];
        $walk = function (array $node, string $path) use (&$walk, &$found, $skipTop): void {
            foreach ($node as $key => $value) {
                $p = $path === '' ? (string) $key : $path.'.'.$key;
                if ($path === '' && in_array((string) $key, $skipTop, true)) {
                    continue;
                }
                if (is_array($value)) {
                    $walk($value, $p);
                    continue;
                }
                if (preg_match('/address|name|contact|phone|mobile|city|province|state|zip|postal|country|buyer|receiv|consignee|email|encrypt|mask|street/i', (string) $key)) {
                    $found++;
                    $this->line(sprintf('  %-52s %s', $p, mb_substr((string) json_encode($value), 0, 80)));
                }
            }
        };
        $walk($root, '');
        if ($found === 0) {
            $this->warn('  (none) - Alibaba did not include any buyer or address data in the order response.');
        }

        $lines = AlibabaOrderMetric::query()->where('order_id', $orderId)->orderBy('id')->get();
        $detail = $formatter->formatOrder($root, $lines, $line);
        $this->newLine();
        $this->info('What the app resolves from it:');
        foreach ([
            'buyer name' => $detail['buyer']['name'] ?? null,
            'recipient' => $detail['shipping']['recipient'] ?? null,
            'address' => $detail['shipping']['detail_address'] ?? $detail['shipping']['address_line_1'] ?? null,
            'city' => $detail['shipping']['city'] ?? null,
            'province' => $detail['shipping']['province'] ?? null,
            'zip' => $detail['shipping']['zip'] ?? null,
            'country' => $detail['shipping']['country'] ?? null,
            'phone' => $detail['shipping']['phone'] ?? null,
            'email' => $detail['shipping']['email'] ?? null,
        ] as $label => $value) {
            $this->line(sprintf('  %-12s %s', $label, $value !== null && $value !== '' ? $value : '-'));
        }

        if ($this->option('sync')) {
            $this->newLine();
            $result = $push->syncShippingAddressToShopify($line);
            $this->line(($result['success'] ? 'OK: ' : 'Not updated: ').$result['message']);
        }

        return self::SUCCESS;
    }
}
