<?php

namespace App\Console\Commands;

use App\Services\WalmartApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pulls returns / refunds for marketplaces that have no returns table of their own into `marketplace_returns`.
 *
 *   php artisan returns:sync                       last 90 days, all channels (the daily schedule)
 *   php artisan returns:sync --lifetime            about the last 2 years
 *   php artisan returns:sync --channel=walmart     walmart | shopifyb2c
 */
class SyncMarketplaceReturns extends Command
{
    protected $signature = 'returns:sync
        {--days=90 : How many days back to fetch}
        {--lifetime : Fetch about the last 2 years}
        {--channel=all : all | walmart | shopifyb2c | reverb | newegg | shein | faire | macy | bestbuy | purchasingpower}';

    protected $description = 'Fetch marketplace returns / refunds (Walmart, Shopify B2C, Reverb, Newegg, Shein, Faire, Macy\'s, Best Buy, Purchasing Power) into marketplace_returns';

    private const CHANNELS = ['walmart', 'shopifyb2c', 'reverb', 'newegg', 'shein', 'faire', 'macy', 'bestbuy', 'purchasingpower'];

    public function handle(): int
    {
        if (! Schema::hasTable('marketplace_returns')) {
            $this->error('The marketplace_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $channels = $this->option('channel') === 'all' ? self::CHANNELS : [(string) $this->option('channel')];
        foreach ($channels as $c) {
            if (! in_array($c, self::CHANNELS, true)) {
                $this->error('Unknown channel "'.$c.'". Use all or one of: '.implode(', ', self::CHANNELS).'.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;
        foreach ($channels as $channel) {
            $this->line('== '.$channel);
            try {
                $rows = match ($channel) {
                    'walmart' => $this->walmart($days),
                    'shopifyb2c' => $this->shopify($days),
                    'reverb' => $this->reverb($days),
                    'newegg' => $this->newegg($days),
                    'shein' => $this->shein($days),
                    'faire' => $this->faireFromOrders($days),
                    'macy' => $this->miraklFromOrders("Macy's, Inc.", $days),
                    'bestbuy' => $this->miraklFromOrders('Best Buy USA', $days),
                    'purchasingpower' => $this->purchasingPowerFromOrders($days),
                };
            } catch (\Throwable $e) {
                $this->warn('  failed: '.$e->getMessage());
                Log::error('returns:sync failed', ['channel' => $channel, 'error' => $e->getMessage()]);

                continue;
            }
            $saved = $this->save($channel, $rows);
            $total += $saved;
            $this->info('  '.$saved.' return rows written');
        }
        $this->info('Done. '.$total.' return rows written.');

        return self::SUCCESS;
    }

    // ---------------------------------------------------------------- Walmart

    /**
     * Walmart Returns API: GET /v3/returns (by return creation date).
     *
     * @return list<array<string, mixed>>
     */
    private function walmart(int $days): array
    {
        $api = app(WalmartApiService::class);
        $base = rtrim((string) preg_replace('#/v3$#', '', rtrim((string) config('services.walmart.api_endpoint', ''), '/')), '/');
        if ($base === '') {
            $base = 'https://marketplace.walmartapis.com';
        }

        $out = [];
        $floor = Carbon::now('UTC')->subDays($days)->startOfDay();
        $cursor = Carbon::now('UTC');
        while ($cursor->gt($floor)) {
            $start = $cursor->copy()->subDays(30);
            if ($start->lt($floor)) {
                $start = $floor->copy();
            }

            $token = $api->getAccessToken();
            if (! $token) {
                throw new \RuntimeException('Walmart access token missing (check WALMART_CLIENT_ID / SECRET).');
            }

            $query = [
                'returnCreationStartDate' => $start->format('Y-m-d\TH:i:s\Z'),
                'returnCreationEndDate' => $cursor->format('Y-m-d\TH:i:s\Z'),
                'limit' => 200,
            ];
            $path = '/v3/returns';
            $count = 0;
            for ($page = 0; $page < 100; $page++) {
                $res = Http::withoutVerifying()->timeout(60)->withHeaders([
                    'WM_SEC.ACCESS_TOKEN' => $token,
                    'WM_QOS.CORRELATION_ID' => (string) Str::uuid(),
                    'WM_SVC.NAME' => 'Walmart Marketplace',
                    'WM_MARKET_ID' => (string) config('services.walmart.marketplace_id'),
                    'Accept' => 'application/json',
                ])->get($base.$path, $query);

                if (! $res->successful()) {
                    $this->warn('  Walmart HTTP '.$res->status().': '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $res->body())), 0, 250));

                    return $out;
                }

                $orders = (array) ($res->json('returnOrders') ?? []);
                foreach ($orders as $ro) {
                    foreach ($this->walmartLines((array) $ro) as $row) {
                        $out[] = $row;
                        $count++;
                    }
                }

                $next = (string) ($res->json('meta.nextCursor') ?? '');
                if ($next === '' || $orders === []) {
                    break;
                }
                // nextCursor is a ready-made query string ("?limit=..&nextCursor=..")
                parse_str(ltrim($next, '?'), $query);
                usleep(300000);
            }
            $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.$count.' lines');
            $cursor = $start->copy()->subSecond();
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $ro
     * @return list<array<string, mixed>>
     */
    private function walmartLines(array $ro): array
    {
        $returnId = (string) ($ro['returnOrderId'] ?? '');
        if ($returnId === '') {
            return [];
        }
        $date = $this->toDate($ro['returnOrderDate'] ?? $ro['returnCreationDate'] ?? null);
        $rows = [];
        foreach ((array) ($ro['returnOrderLines'] ?? []) as $i => $line) {
            $line = (array) $line;
            $lineId = (string) ($line['returnOrderLineNumber'] ?? $i);
            $qty = $this->find($line, ['returnQuantity', 'measurementValue', 'quantity', 'refundedQty']);
            $refund = $this->find($line, ['totalRefundAmount', 'refundAmount', 'currencyAmount']);
            $rows[] = [
                'return_id' => $returnId,
                'line_id' => $lineId,
                'return_date' => $date,
                'order_id' => (string) ($ro['customerOrderId'] ?? $ro['salesOrderId'] ?? ''),
                'sku' => trim((string) (data_get($line, 'item.sku') ?? $this->find($line, ['sku']) ?? '')),
                'quantity' => is_numeric($qty) ? max(1, (int) $qty) : 1,
                'reason' => ($r = $this->find($line, ['returnReason', 'returnReasonDesc'])) ? (string) $r : null,
                'return_type' => ! empty($ro['returnType']) ? (string) $ro['returnType'] : null,
                'status' => ($s = $this->find($line, ['status', 'returnStatus'])) ? (string) $s : null,
                'refund_amount' => is_numeric($refund) ? (float) $refund : null,
                'currency' => 'USD',
                'raw' => ['return' => array_diff_key($ro, ['returnOrderLines' => 1]), 'line' => $line],
            ];
        }

        return $rows;
    }

    // ---------------------------------------------------------------- Shopify B2C

    /**
     * Refunds on refunded / partially refunded orders (Shopify Admin REST orders.json).
     *
     * @return list<array<string, mixed>>
     */
    private function shopify(int $days): array
    {
        $domain = str_replace(['https://', 'http://'], '', rtrim((string) (config('services.shopify.store_url') ?: config('services.shopify.domain')), '/'));
        $token = config('services.shopify.access_token') ?: config('services.shopify.password');
        if ($domain === '' || ! $token) {
            throw new \RuntimeException('Shopify store URL / token missing in config.');
        }
        $version = (string) (config('services.shopify.api_version') ?: '2024-10');
        $since = $days >= 730 ? null : Carbon::now('UTC')->subDays($days);

        $out = [];
        foreach (['refunded', 'partially_refunded'] as $financial) {
            $url = "https://{$domain}/admin/api/{$version}/orders.json";
            $params = ['status' => 'any', 'financial_status' => $financial, 'limit' => 250, 'fields' => 'id,name,refunds'];
            if ($since) {
                $params['updated_at_min'] = $since->format('Y-m-d\TH:i:s\Z');
            }

            for ($page = 0; $page < 400; $page++) {
                $res = Http::withoutVerifying()->timeout(60)->withHeaders(['X-Shopify-Access-Token' => $token])->get($url, $params);
                if (! $res->successful()) {
                    $this->warn('  Shopify HTTP '.$res->status().': '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $res->body())), 0, 250));
                    break;
                }
                foreach ((array) $res->json('orders') as $order) {
                    foreach ((array) ($order['refunds'] ?? []) as $refund) {
                        foreach ((array) ($refund['refund_line_items'] ?? []) as $rli) {
                            $qty = (int) ($rli['quantity'] ?? 0);
                            if ($qty < 1) {
                                continue;
                            }
                            $out[] = [
                                'return_id' => (string) $refund['id'],
                                'line_id' => (string) ($rli['id'] ?? ''),
                                'return_date' => $this->toDate($refund['created_at'] ?? null),
                                'order_id' => (string) ($order['name'] ?? $order['id'] ?? ''),
                                'sku' => trim((string) data_get($rli, 'line_item.sku', '')),
                                'quantity' => $qty,
                                'reason' => ! empty($refund['note']) ? (string) $refund['note'] : null,
                                'return_type' => ! empty($rli['restock_type']) ? (string) $rli['restock_type'] : null,
                                'status' => 'Refunded',
                                'refund_amount' => isset($rli['subtotal']) ? (float) $rli['subtotal'] : null,
                                'currency' => data_get($rli, 'subtotal_set.shop_money.currency_code'),
                                'raw' => ['refund_id' => $refund['id'], 'line' => $rli],
                            ];
                        }
                    }
                }

                $link = (string) $res->header('Link');
                if (! preg_match('/<([^>]+)>;\s*rel="next"/', $link, $m)) {
                    break;
                }
                parse_str((string) parse_url($m[1], PHP_URL_QUERY), $params); // page_info cursor (+ limit, fields)
                usleep(400000);
            }
            $this->info('  '.$financial.': '.count($out).' lines so far');
        }

        return $out;
    }

    // ---------------------------------------------------------------- Reverb

    /**
     * Reverb refund requests (GET /my/refund_requests/selling), every state.
     *
     * @return list<array<string, mixed>>
     */
    private function reverb(int $days): array
    {
        $token = \App\Services\ReverbApiService::getReverbBearerToken();
        if (! $token) {
            throw new \RuntimeException('Reverb token missing (check REVERB_TOKEN / OAuth settings).');
        }
        $base = rtrim((string) config('services.reverb.api_url', 'https://api.reverb.com/api'), '/');

        $out = [];
        $floor = Carbon::now('UTC')->subDays($days)->startOfDay();
        $cursor = Carbon::now('UTC');
        while ($cursor->gt($floor)) {
            $start = $cursor->copy()->subDays(30);
            if ($start->lt($floor)) {
                $start = $floor->copy();
            }
            $count = 0;
            for ($page = 1; $page <= 100; $page++) {
                $qs = http_build_query([
                    'created_start_date' => $start->format('Y-m-d\TH:i:sP'),
                    'created_end_date' => $cursor->format('Y-m-d\TH:i:sP'),
                    'state' => ['pending_seller_response', 'conditionally_approved', 'approved', 'denied'],
                    'per_page' => 50,
                    'page' => $page,
                ]);
                $qs = preg_replace('/%5B\d+%5D/', '%5B%5D', $qs);
                $res = Http::withoutVerifying()->timeout(60)->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'application/hal+json',
                    'Content-Type' => 'application/hal+json',
                    'Accept-Version' => '3.0',
                ])->get($base.'/my/refund_requests/selling?'.$qs);

                if (! $res->successful()) {
                    $this->warn('  Reverb HTTP '.$res->status().': '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $res->body())), 0, 250));

                    return $out;
                }
                $items = (array) ($res->json('refund_requests') ?? []);
                foreach ($items as $rr) {
                    $rr = (array) $rr;
                    $order = (array) ($rr['order'] ?? []);
                    $out[] = [
                        'return_id' => (string) ($rr['id'] ?? ''),
                        'line_id' => '',
                        'return_date' => $this->toDate($rr['created_at'] ?? null),
                        'order_id' => (string) ($order['order_number'] ?? ''),
                        'sku' => trim((string) ($order['sku'] ?? '')),
                        'quantity' => max(1, (int) ($order['quantity'] ?? 1)),
                        'reason' => ! empty($rr['reason']) ? (string) $rr['reason'] : null,
                        'return_type' => ! empty($rr['refund_type']) ? (string) $rr['refund_type'] : null,
                        'status' => ! empty($rr['state']) ? (string) $rr['state'] : null,
                        'refund_amount' => is_numeric(data_get($rr, 'amount.amount')) ? (float) data_get($rr, 'amount.amount') : null,
                        'currency' => data_get($rr, 'amount.currency'),
                        'raw' => ['refund_request' => array_diff_key($rr, ['order' => 1]), 'order' => array_intersect_key($order, array_flip(['order_number', 'sku', 'title', 'product_id', 'quantity']))],
                    ];
                    $count++;
                }
                if ($page >= (int) ($res->json('total_pages') ?? 1) || $items === []) {
                    break;
                }
                usleep(250000);
            }
            $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.$count.' refund requests');
            $cursor = $start->copy()->subSecond();
        }

        return array_values(array_filter($out, fn ($r) => $r['return_id'] !== ''));
    }

    // ---------------------------------------------------------------- Newegg

    /**
     * Newegg RMA list (PUT /marketplace/servicemgmt/rma/rmainfo).
     *
     * @return list<array<string, mixed>>
     */
    private function newegg(int $days): array
    {
        $api = app(\App\Services\NeweggApiService::class);
        if (! $api->isConfigured()) {
            throw new \RuntimeException('Newegg API credentials missing.');
        }

        $out = [];
        $floor = Carbon::now('America/Los_Angeles')->subDays($days)->startOfDay();
        $cursor = Carbon::now('America/Los_Angeles');
        while ($cursor->gt($floor)) {
            $start = $cursor->copy()->subDays(30);
            if ($start->lt($floor)) {
                $start = $floor->copy();
            }
            $count = 0;
            for ($page = 1; $page <= 100; $page++) {
                $res = $api->request('PUT', '/marketplace/servicemgmt/rma/rmainfo', ['version' => '320'], [
                    'OperationType' => 'GetRMAInfoRequest',
                    'RequestBody' => [
                        'PageInfo' => ['PageIndex' => (string) $page, 'PageSize' => '100'],
                        'KeywordsType' => '0',
                        'Status' => '0',
                        'RMADateFrom' => $start->format('Y-m-d'),
                        'RMADateTo' => $cursor->format('Y-m-d'),
                        'RMAType' => '0',
                        'ProcessedBy' => '0',
                    ],
                ]);
                if (empty($res['ok']) || ! is_array($res['json'])) {
                    $this->warn('  Newegg HTTP '.($res['status'] ?? 0).': '.mb_substr((string) ($res['error'] ?? $res['raw'] ?? ''), 0, 250));

                    return $out;
                }
                $json = $res['json'];
                if (isset($json['IsSuccess']) && $json['IsSuccess'] === false) {
                    $this->warn('  Newegg: '.mb_substr(json_encode($json['Errors'] ?? $json['ResponseBody'] ?? $json, JSON_UNESCAPED_SLASHES) ?: '', 0, 250));

                    return $out;
                }

                $rmas = $this->nodesWithKeys($json, ['RMANumber']);
                foreach ($rmas as $rma) {
                    $lines = $this->nodesWithKeys($rma, ['SellerPartNumber']);
                    if ($lines === []) {
                        $lines = [[]];
                    }
                    foreach ($lines as $i => $line) {
                        $qty = $line['ReturnQuantity'] ?? null;
                        $unit = $line['ReturnUnitPrice'] ?? null;
                        $out[] = [
                            'return_id' => (string) $rma['RMANumber'],
                            'line_id' => (string) ($line['SellerPartNumber'] ?? $i),
                            'return_date' => $this->toDate($rma['RMADate'] ?? null, 'America/Los_Angeles'),
                            'order_id' => (string) ($rma['OrderNumber'] ?? ''),
                            'sku' => trim((string) ($line['SellerPartNumber'] ?? '')),
                            'quantity' => is_numeric($qty) ? max(1, (int) $qty) : 1,
                            'reason' => ! empty($line['RMAReasonDescription']) ? (string) $line['RMAReasonDescription'] : (! empty($line['RMAReason']) ? 'Reason '.$line['RMAReason'] : null),
                            'return_type' => ! empty($rma['RMATypeDescription']) ? (string) $rma['RMATypeDescription'] : null,
                            'status' => ! empty($rma['RMAStatusDescription']) ? (string) $rma['RMAStatusDescription'] : null,
                            'refund_amount' => is_numeric($unit) && is_numeric($qty) ? (float) $unit * (int) $qty : null,
                            'currency' => 'USD',
                            'raw' => ['rma' => array_filter($rma, 'is_scalar'), 'line' => $line],
                        ];
                        $count++;
                    }
                }

                $pages = (int) ($this->findFirst($json, ['TotalPageCount']) ?? 1);
                if ($page >= $pages || $rmas === []) {
                    break;
                }
                usleep(500000);
            }
            $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.$count.' lines');
            $cursor = $start->copy()->subDay();
        }

        return $out;
    }

    // ---------------------------------------------------------------- Shein

    /**
     * Shein return orders (POST /open-api/return-order/list, 48-hour windows, then /details).
     *
     * @return list<array<string, mixed>>
     */
    private function shein(int $days): array
    {
        $signer = new class extends \App\Services\SheinApiService
        {
            public function headersFor(string $endpoint): array
            {
                return $this->buildSheinAuthHeaders($endpoint);
            }
        };
        $base = rtrim((string) (config('services.shein.base_url') ?: 'https://openapi.sheincorp.com'), '/');
        $post = function (string $endpoint, array $body) use ($signer, $base) {
            return Http::withoutVerifying()->timeout(60)->withHeaders($signer->headersFor($endpoint))->post($base.$endpoint, $body);
        };

        $out = [];
        $floor = Carbon::now()->subDays($days)->startOfDay();
        $cursor = Carbon::now();
        $failed = 0;
        while ($cursor->gt($floor)) {
            $start = $cursor->copy()->subHours(47);
            if ($start->lt($floor)) {
                $start = $floor->copy();
            }

            $numbers = [];
            for ($page = 1; $page <= 50; $page++) {
                $res = $post('/open-api/return-order/list', [
                    'queryType' => 1,
                    'startTime' => $start->format('Y-m-d H:i:s'),
                    'endTime' => $cursor->format('Y-m-d H:i:s'),
                    'page' => $page,
                    'pageSize' => 30,
                ]);
                $code = (string) ($res->json('code') ?? '');
                if (! $res->successful() || ($code !== '' && $code !== '0')) {
                    if (++$failed <= 2) {
                        $this->warn('  Shein '.$res->status().': '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $res->body())), 0, 250));
                    }
                    if ($failed >= 3) {
                        return $out;
                    }

                    break;
                }
                $list = (array) ($res->json('info.returnOrderList') ?? []);
                foreach ($list as $r) {
                    if (! empty($r['returnOrderNo'])) {
                        $numbers[(string) $r['returnOrderNo']] = (array) $r;
                    }
                }
                if (count($list) < 30) {
                    break;
                }
                usleep(250000);
            }

            foreach (array_chunk(array_keys($numbers), 30) as $chunk) {
                $res = $post('/open-api/return-order/details', ['returnOrderNoList' => array_values($chunk)]);
                $details = $res->successful() ? $this->nodesWithKeys($res->json() ?? [], ['returnOrderNo']) : [];
                $seen = [];
                foreach ($details as $d) {
                    $no = (string) $d['returnOrderNo'];
                    if (isset($seen[$no]) || ! isset($numbers[$no])) {
                        continue;
                    }
                    $seen[$no] = true;
                    $head = $numbers[$no];
                    $lines = array_values(array_filter(
                        $this->nodesWithKeys($d, ['supplierSku', 'sellerSku', 'skuCode', 'sku']),
                        fn ($n) => ! isset($n['returnOrderNo'])
                    ));
                    if ($lines === []) {
                        $lines = [[]];
                    }
                    foreach ($lines as $i => $line) {
                        $sku = $line['supplierSku'] ?? $line['sellerSku'] ?? $line['skuCode'] ?? $line['sku'] ?? '';
                        $qty = $line['returnQuantity'] ?? $line['quantity'] ?? $line['num'] ?? null;
                        $out[] = [
                            'return_id' => $no,
                            'line_id' => (string) ($sku !== '' ? $sku : $i),
                            'return_date' => $this->toDate($head['requestReturnTime'] ?? $head['addTime'] ?? null),
                            'order_id' => (string) ($this->findFirst($d, ['orderNo', 'orderNumber', 'platformOrderNo']) ?? ''),
                            'sku' => trim((string) $sku),
                            'quantity' => is_numeric($qty) ? max(1, (int) $qty) : 1,
                            'reason' => ($r = $this->findFirst($line !== [] ? $line : $d, ['returnReason', 'reason', 'returnReasonName'])) ? (string) $r : null,
                            'return_type' => null,
                            'status' => isset($head['returnOrderStatus']) ? 'Status '.$head['returnOrderStatus'] : null,
                            'refund_amount' => is_numeric($a = $this->findFirst($line !== [] ? $line : $d, ['refundAmount', 'returnAmount'])) ? (float) $a : null,
                            'currency' => 'USD',
                            'raw' => ['head' => $head, 'line' => $line],
                        ];
                    }
                }
                // returns the details call did not describe are kept without SKU
                foreach (array_diff_key(array_flip($chunk), $seen) as $no => $_) {
                    $head = $numbers[$no];
                    $out[] = [
                        'return_id' => (string) $no, 'line_id' => '', 'return_date' => $this->toDate($head['requestReturnTime'] ?? $head['addTime'] ?? null),
                        'order_id' => '', 'sku' => '', 'quantity' => 1, 'reason' => null, 'return_type' => null,
                        'status' => isset($head['returnOrderStatus']) ? 'Status '.$head['returnOrderStatus'] : null,
                        'refund_amount' => null, 'currency' => 'USD', 'raw' => ['head' => $head],
                    ];
                }
                usleep(250000);
            }

            $cursor = $start->copy()->subSecond();
            usleep(150000);
        }
        $this->info('  '.count($out).' lines');

        return $out;
    }

    // ------------------------------------------------- derived from stored orders

    /** Faire has no returns API: an item shows up as RETURNED in the orders already stored in faire_order_metrics. */
    private function faireFromOrders(int $days): array
    {
        if (! Schema::hasTable('faire_order_metrics')) {
            throw new \RuntimeException('faire_order_metrics table missing.');
        }
        $q = DB::table('faire_order_metrics')->where(function ($w) {
            $w->where('raw_payload', 'like', '%RETURNED%')->orWhere('status', 'like', '%return%')->orWhere('status', 'like', '%refund%');
        });
        if ($days < 730) {
            $q->where('updated_at', '>=', now()->subDays($days));
        }
        $out = [];
        foreach ($q->get(['order_id', 'order_number', 'status', 'sku', 'quantity', 'amount', 'updated_at']) as $r) {
            $out[] = [
                'return_id' => (string) $r->order_id, 'line_id' => '', 'return_date' => $this->toDate($r->updated_at),
                'order_id' => (string) ($r->order_number ?: $r->order_id), 'sku' => trim((string) $r->sku),
                'quantity' => max(1, (int) $r->quantity), 'reason' => null, 'return_type' => null,
                'status' => 'Returned', 'refund_amount' => $r->amount !== null ? (float) $r->amount : null,
                'currency' => 'USD', 'raw' => ['source' => 'faire_order_metrics', 'order_status' => $r->status],
            ];
        }
        $this->info('  '.count($out).' returned lines found in stored Faire orders');

        return $out;
    }

    /** Macy's / Best Buy (Mirakl): order lines already stored in mirakl_daily_data that are refunded / returned. */
    private function miraklFromOrders(string $channelName, int $days): array
    {
        if (! Schema::hasTable('mirakl_daily_data')) {
            throw new \RuntimeException('mirakl_daily_data table missing.');
        }
        $q = DB::table('mirakl_daily_data')->where('channel_name', $channelName)
            ->where(fn ($w) => $w->where('status', 'like', '%REFUND%')->orWhere('status', 'like', '%RETURN%'));
        if ($days < 730) {
            $q->where('order_updated_at', '>=', now()->subDays($days));
        }
        $out = [];
        foreach ($q->get(['order_id', 'order_line_id', 'status', 'sku', 'quantity', 'unit_price', 'currency', 'order_updated_at', 'order_created_at']) as $r) {
            $qty = max(1, (int) $r->quantity);
            $out[] = [
                'return_id' => (string) $r->order_line_id, 'line_id' => '', 'return_date' => $this->toDate($r->order_updated_at ?: $r->order_created_at),
                'order_id' => (string) $r->order_id, 'sku' => trim((string) $r->sku), 'quantity' => $qty,
                'reason' => null, 'return_type' => null, 'status' => (string) $r->status,
                'refund_amount' => $r->unit_price !== null ? (float) $r->unit_price * $qty : null,
                'currency' => $r->currency ?: 'USD', 'raw' => ['source' => 'mirakl_daily_data', 'channel' => $channelName],
            ];
        }
        $this->info('  '.count($out).' refunded lines found in stored orders');

        return $out;
    }

    /** Purchasing Power: refunded / returned lines already stored in purchasing_power_sales. */
    private function purchasingPowerFromOrders(int $days): array
    {
        if (! Schema::hasTable('purchasing_power_sales')) {
            throw new \RuntimeException('purchasing_power_sales table missing.');
        }
        $q = DB::table('purchasing_power_sales')
            ->where(fn ($w) => $w->where('status', 'like', '%REFUND%')->orWhere('status', 'like', '%RETURN%'));
        if ($days < 730) {
            $q->where('updated_at', '>=', now()->subDays($days));
        }
        $out = [];
        foreach ($q->get(['order_number', 'order_id', 'status', 'product_sku', 'offer_sku', 'quantity', 'amount', 'currency', 'date_created', 'updated_at']) as $r) {
            $out[] = [
                'return_id' => (string) ($r->order_number ?: $r->order_id), 'line_id' => '', 'return_date' => $this->toDate($r->updated_at ?: $r->date_created),
                'order_id' => (string) ($r->order_number ?: $r->order_id), 'sku' => trim((string) ($r->product_sku ?: $r->offer_sku)),
                'quantity' => max(1, (int) $r->quantity), 'reason' => null, 'return_type' => null, 'status' => (string) $r->status,
                'refund_amount' => $r->amount !== null ? (float) $r->amount : null,
                'currency' => $r->currency ?: 'USD', 'raw' => ['source' => 'purchasing_power_sales'],
            ];
        }
        $this->info('  '.count($out).' refunded lines found in stored orders');

        return $out;
    }

    /**
     * Every nested array (including $data itself) that has at least one of $keys.
     *
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private function nodesWithKeys(mixed $data, array $keys): array
    {
        $found = [];
        $walk = function ($node) use (&$walk, &$found, $keys): void {
            if (! is_array($node)) {
                return;
            }
            if (! array_is_list($node)) {
                foreach ($keys as $k) {
                    if (array_key_exists($k, $node) && ! is_array($node[$k])) {
                        $found[] = $node;
                        break;
                    }
                }
            }
            foreach ($node as $v) {
                if (is_array($v)) {
                    $walk($v);
                }
            }
        };
        $walk($data);

        return $found;
    }

    /** @param list<string> $keys */
    private function findFirst(mixed $data, array $keys): mixed
    {
        return $this->find($data, $keys);
    }
    // ---------------------------------------------------------------- helpers

    private function toDate(mixed $v, string $tz = 'UTC'): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if (is_numeric($v)) {
                $n = (float) $v;
                if ($n > 1e12) {
                    $n /= 1000;
                }

                return Carbon::createFromTimestamp((int) $n)->format('Y-m-d H:i:s');
            }

            return Carbon::parse((string) $v, $tz)->utc()->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** First scalar value for any of $keys, searching nested arrays. */
    private function find(mixed $data, array $keys): mixed
    {
        if (! is_array($data)) {
            return null;
        }
        foreach ($keys as $k) {
            foreach ($data as $dk => $v) {
                if (is_string($dk) && strcasecmp($dk, $k) === 0 && ! is_array($v) && $v !== null && $v !== '') {
                    return $v;
                }
            }
        }
        foreach ($data as $v) {
            if (is_array($v) && ($hit = $this->find($v, $keys)) !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function save(string $channel, array $rows): int
    {
        $now = now();
        $batch = [];
        foreach ($rows as $r) {
            $hash = sha1($channel.'|'.$r['return_id'].'|'.($r['line_id'] ?? '').'|'.($r['sku'] ?? ''));
            $batch[$hash] = [
                'row_hash' => $hash,
                'channel' => $channel,
                'return_id' => mb_substr((string) $r['return_id'], 0, 64),
                'return_date' => $r['return_date'],
                'order_id' => ($r['order_id'] ?? '') !== '' ? mb_substr((string) $r['order_id'], 0, 64) : null,
                'sku' => ($r['sku'] ?? '') !== '' ? mb_substr((string) $r['sku'], 0, 128) : null,
                'quantity' => max(1, (int) $r['quantity']),
                'reason' => $r['reason'] ? mb_substr((string) $r['reason'], 0, 255) : null,
                'return_type' => $r['return_type'] ? mb_substr((string) $r['return_type'], 0, 40) : null,
                'status' => $r['status'] ? mb_substr((string) $r['status'], 0, 80) : null,
                'refund_amount' => $r['refund_amount'] !== null ? round((float) $r['refund_amount'], 2) : null,
                'currency' => $r['currency'] ? mb_substr((string) $r['currency'], 0, 8) : null,
                'raw_json' => json_encode($r['raw'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 300) as $chunk) {
            DB::table('marketplace_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'order_id', 'sku', 'quantity', 'reason', 'return_type', 'status', 'refund_amount', 'currency', 'raw_json', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
