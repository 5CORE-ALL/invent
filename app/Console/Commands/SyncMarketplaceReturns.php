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
        {--channel=all : all | walmart | shopifyb2c}';

    protected $description = 'Fetch Walmart returns and Shopify B2C refunds into marketplace_returns';

    private const CHANNELS = ['walmart', 'shopifyb2c'];

    public function handle(): int
    {
        if (! Schema::hasTable('marketplace_returns')) {
            $this->error('The marketplace_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $channels = $this->option('channel') === 'all' ? self::CHANNELS : [(string) $this->option('channel')];
        foreach ($channels as $c) {
            if (! in_array($c, self::CHANNELS, true)) {
                $this->error('Unknown channel "'.$c.'". Use all, walmart or shopifyb2c.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;
        foreach ($channels as $channel) {
            $this->line('== '.$channel);
            try {
                $rows = $channel === 'walmart' ? $this->walmart($days) : $this->shopify($days);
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

    // ---------------------------------------------------------------- helpers

    private function toDate(mixed $v): ?string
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

            return Carbon::parse((string) $v)->utc()->format('Y-m-d H:i:s');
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
