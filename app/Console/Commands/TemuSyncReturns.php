<?php

namespace App\Console\Commands;

use App\Services\Temu2ApiService;
use App\Services\TemuApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls Temu after-sales / return records for Temu 1 and Temu 2 into `temu_returns`.
 *
 *   php artisan temu:sync-returns --probe              find which Temu API type answers for the account (prints each result)
 *   php artisan temu:sync-returns --type=bg.xxx.get    sync with that API type (the working one is remembered in cache)
 *   php artisan temu:sync-returns                      last 90 days, both accounts
 *   php artisan temu:sync-returns --lifetime           about the last 2 years
 */
class TemuSyncReturns extends Command
{
    protected $signature = 'temu:sync-returns
        {--days=90 : How many days back to fetch}
        {--lifetime : Fetch about the last 2 years}
        {--account=all : all | temu1 | temu2}
        {--type= : Temu API type to call (default: the one that worked before, else the candidates below)}
        {--probe : Only try the candidate API types and print what Temu answers}';

    protected $description = 'Fetch Temu 1 / Temu 2 returns (after-sales) into temu_returns';

    private const WINDOW_DAYS = 30;

    private const ACCOUNTS = [
        'temu1' => TemuApiService::class,
        'temu2' => Temu2ApiService::class,
    ];

    /** Temu after-sales list APIs to try, most likely first. */
    private const CANDIDATE_TYPES = [
        'bg.aftersales.aftersales.list.get',
        'bg.aftersales.list.get',
        'bg.order.aftersales.list.get',
        'bg.aftersales.refund.list.get',
        'bg.order.refund.list.get',
        'bg.order.return.list.get',
        'bg.aftersales.return.list.get',
        'bg.refund.list.get',
        'bg.return.list.get',
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('temu_returns')) {
            $this->error('The temu_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $accounts = $this->option('account') === 'all' ? array_keys(self::ACCOUNTS) : [(string) $this->option('account')];
        foreach ($accounts as $a) {
            if (! isset(self::ACCOUNTS[$a])) {
                $this->error('Unknown account "'.$a.'". Use all, temu1 or temu2.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;

        foreach ($accounts as $account) {
            $this->line('== '.$account);
            /** @var TemuApiService $api */
            $api = app(self::ACCOUNTS[$account]);

            if ($this->option('probe')) {
                $this->probe($api);

                continue;
            }

            $type = $this->resolveType($api, $account);
            if ($type === null) {
                $this->warn('  no Temu after-sales API answered. Run: php artisan temu:sync-returns --probe   and send me the output.');

                continue;
            }
            $this->line('  API type: '.$type);

            $floor = Carbon::now()->subDays($days)->startOfDay();
            $cursor = Carbon::now();
            while ($cursor->gt($floor)) {
                $start = $cursor->copy()->subDays(self::WINDOW_DAYS);
                if ($start->lt($floor)) {
                    $start = $floor->copy();
                }
                $items = $this->fetchWindow($api, $type, $start, $cursor);
                if ($items === null) {
                    $this->warn('  '.$start->toDateString().' -> '.$cursor->toDateString().': could not be fetched; stopping this account');

                    break;
                }
                $total += $this->store($account, $items);
                $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.count($items).' records');
                $cursor = $start->copy()->subSecond();
            }
        }

        if (! $this->option('probe')) {
            $this->info('Done. '.$total.' return rows written.');
        }

        return self::SUCCESS;
    }

    private function probe(TemuApiService $api): void
    {
        foreach (self::CANDIDATE_TYPES as $type) {
            $res = $api->callOpenApi($type, $this->params(Carbon::now()->subDays(30), Carbon::now(), 1, 10), 30);
            if (! empty($res['success'])) {
                $result = $res['result'] ?? [];
                $keys = is_array($result) ? implode(',', array_slice(array_keys($result), 0, 12)) : gettype($result);
                $this->info('  OK   '.$type.'  result keys: '.$keys);
                $this->line('       '.mb_substr(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '', 0, 600));
            } else {
                $this->line('  FAIL '.$type.'  '.mb_substr((string) ($res['message'] ?? 'unknown'), 0, 160));
            }
        }
    }

    private function resolveType(TemuApiService $api, string $account): ?string
    {
        $forced = trim((string) $this->option('type'));
        if ($forced !== '') {
            cache()->forever('temu_returns_type:'.$account, $forced);

            return $forced;
        }
        $known = cache('temu_returns_type:'.$account);
        if ($known) {
            return (string) $known;
        }
        foreach (self::CANDIDATE_TYPES as $type) {
            $res = $api->callOpenApi($type, $this->params(Carbon::now()->subDays(7), Carbon::now(), 1, 10), 30);
            if (! empty($res['success'])) {
                cache()->forever('temu_returns_type:'.$account, $type);

                return $type;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function params(Carbon $from, Carbon $to, int $page, int $size): array
    {
        return [
            'pageNumber' => $page,
            'pageSize' => $size,
            'createAfter' => $from->timestamp,
            'createBefore' => $to->timestamp,
        ];
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchWindow(TemuApiService $api, string $type, Carbon $from, Carbon $to): ?array
    {
        $all = [];
        for ($page = 1; $page <= 200; $page++) {
            $res = $api->callOpenApi($type, $this->params($from, $to, $page, 100), 60);
            if (empty($res['success'])) {
                $this->warn('  Temu: '.mb_substr((string) ($res['message'] ?? 'unknown error'), 0, 250));
                Log::error('Temu returns: fetch failed', ['type' => $type, 'message' => $res['message'] ?? null]);

                return null;
            }
            $result = (array) ($res['result'] ?? []);
            $items = $this->listIn($result);
            foreach ($items as $it) {
                $all[] = $it;
            }
            $total = (int) ($result['totalItemNum'] ?? $result['totalCount'] ?? $result['total'] ?? 0);
            if (count($items) < 100 || ($total > 0 && $page * 100 >= $total)) {
                break;
            }
            usleep(300000);
        }

        return $all;
    }

    /**
     * The record list inside a result: the first value that is a non-empty list of objects.
     *
     * @param  array<string, mixed>  $result
     * @return list<array<string, mixed>>
     */
    private function listIn(array $result): array
    {
        foreach ($result as $v) {
            if (is_array($v) && $v !== [] && array_is_list($v) && is_array($v[0])) {
                return $v;
            }
        }

        return [];
    }

    /** First value found for any of $keys, searching nested arrays (case-insensitive). */
    private function find(mixed $data, array $keys): mixed
    {
        if (! is_array($data)) {
            return null;
        }
        $lower = array_map('strtolower', $keys);
        foreach ($lower as $k) {
            foreach ($data as $dk => $v) {
                if (is_string($dk) && strtolower($dk) === $k && ! is_array($v) && $v !== null && $v !== '') {
                    return $v;
                }
            }
        }
        foreach ($data as $v) {
            if (is_array($v)) {
                $hit = $this->find($v, $keys);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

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

            return Carbon::parse((string) $v)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function store(string $account, array $items): int
    {
        $now = now();
        $orderTable = $account === 'temu2' ? 'temu2_orders' : 'temu_orders';
        $batch = [];

        foreach ($items as $it) {
            $orderSn = (string) ($this->find($it, ['orderSn', 'subOrderSn', 'order_sn']) ?? '');
            $parentSn = (string) ($this->find($it, ['parentOrderSn', 'parent_order_sn']) ?? '');
            $skuId = (string) ($this->find($it, ['skuId', 'productSkuId', 'sku_id']) ?? '');
            $returnId = (string) ($this->find($it, ['afterSalesSn', 'afterSaleSn', 'afterSalesId', 'returnSn', 'refundSn', 'serviceSn', 'returnId', 'refundId', 'id']) ?? '');
            if ($returnId === '') {
                $returnId = $orderSn !== '' ? $orderSn : sha1(json_encode($it));
            }

            $sku = trim((string) ($this->find($it, ['extCode', 'outSkuSn', 'skuExtCode', 'skuCode', 'sellerSku', 'sku']) ?? ''));
            if ($sku === '' && Schema::hasTable($orderTable)) {
                $q = DB::table($orderTable)->whereNotNull('ext_code')->where('ext_code', '!=', '');
                if ($orderSn !== '') {
                    $q->where('order_sn', $orderSn);
                } elseif ($parentSn !== '' && $skuId !== '') {
                    $q->where('parent_order_sn', $parentSn)->where(fn ($w) => $w->where('sku_id', $skuId)->orWhere('product_sku_id', $skuId));
                } else {
                    $q = null;
                }
                $sku = $q ? (string) ($q->value('ext_code') ?? '') : '';
            }

            $qty = $this->find($it, ['returnQuantity', 'applyQuantity', 'quantity', 'num', 'count']);
            $refund = $this->find($it, ['refundAmount', 'refundPrice', 'applyRefundAmount', 'amount']);
            $reason = $this->find($it, ['reasonDesc', 'afterSalesReason', 'returnReason', 'reason', 'reasonText']);
            $status = $this->find($it, ['statusDesc', 'afterSalesStatusDesc', 'afterSalesStatus', 'status', 'statusText']);
            $hash = sha1($account.'|'.$returnId.'|'.$orderSn.'|'.$skuId);

            $batch[$hash] = [
                'row_hash' => $hash,
                'account' => $account,
                'return_id' => mb_substr($returnId, 0, 64),
                'return_date' => $this->toDate($this->find($it, ['createTime', 'applyTime', 'createdTime', 'gmtCreate', 'afterSalesCreateTime', 'time'])),
                'order_sn' => $orderSn !== '' ? mb_substr($orderSn, 0, 64) : null,
                'parent_order_sn' => $parentSn !== '' ? mb_substr($parentSn, 0, 64) : null,
                'sku_id' => $skuId !== '' ? mb_substr($skuId, 0, 64) : null,
                'sku' => $sku !== '' ? mb_substr($sku, 0, 128) : null,
                'quantity' => max(1, (int) ($qty ?? 1)),
                'reason' => $reason !== null ? mb_substr((string) $reason, 0, 255) : null,
                'status' => $status !== null ? mb_substr((string) $status, 0, 80) : null,
                'refund_amount' => is_numeric($refund) ? round((float) $refund, 2) : null,
                'raw_json' => json_encode($it, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 300) as $chunk) {
            DB::table('temu_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'order_sn', 'parent_order_sn', 'sku_id', 'sku', 'quantity', 'reason', 'status', 'refund_amount', 'raw_json', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
