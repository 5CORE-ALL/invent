<?php

namespace App\Console\Commands;

use App\Services\Temu2ApiService;
use App\Services\Temu3ApiService;
use App\Services\TemuApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls Temu after-sales (returns / refunds) for Temu 1, 2 and 3 into `temu_returns`.
 *
 *   1. bg.aftersales.parentaftersales.list.get  parent after-sales orders created in the window
 *   2. bg.aftersales.aftersales.list.get        their child lines (SKU extCode + quantity)
 *
 *   php artisan temu:sync-returns                  last 90 days, both accounts (the daily schedule)
 *   php artisan temu:sync-returns --lifetime       about the last 2 years
 *   php artisan temu:sync-returns --account=temu2
 */
class TemuSyncReturns extends Command
{
    protected $signature = 'temu:sync-returns
        {--days=90 : How many days back to fetch}
        {--lifetime : Fetch about the last 2 years}
        {--account=all : all | temu1 | temu2 | temu3}';

    protected $description = 'Fetch Temu 1 / Temu 2 returns (after-sales) into temu_returns';

    private const WINDOW_DAYS = 30;

    private const ACCOUNTS = [
        'temu1' => TemuApiService::class,
        'temu2' => Temu2ApiService::class,
        'temu3' => Temu3ApiService::class,
    ];

    /** parentAfterSalesStatus => text (Temu "Return and Refund Guide"). */
    private const STATUS = [
        1 => 'Requested',
        2 => 'Package shipped',
        3 => 'Received, pending merchant',
        4 => 'Refund processing',
        5 => 'Refunded',
        6 => 'Cancelled by buyer',
        7 => 'Rejected',
        8 => 'Return label, pending review',
        9 => 'Refund processing',
        10 => 'Return requested',
        11 => 'Platform reviewing',
    ];

    private const TYPE = [1 => 'Refund only', 2 => 'Return and refund'];

    public function handle(): int
    {
        if (! Schema::hasTable('temu_returns')) {
            $this->error('The temu_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $accounts = $this->option('account') === 'all' ? array_keys(self::ACCOUNTS) : [(string) $this->option('account')];
        foreach ($accounts as $a) {
            if (! isset(self::ACCOUNTS[$a])) {
                $this->error('Unknown account "'.$a.'". Use all, temu1, temu2 or temu3.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;

        foreach ($accounts as $account) {
            $this->line('== '.$account);
            /** @var TemuApiService $api */
            $api = app(self::ACCOUNTS[$account]);

            $floor = Carbon::now()->subDays($days)->startOfDay();
            $cursor = Carbon::now();
            while ($cursor->gt($floor)) {
                $start = $cursor->copy()->subDays(self::WINDOW_DAYS);
                if ($start->lt($floor)) {
                    $start = $floor->copy();
                }

                $parents = $this->fetchParents($api, $start, $cursor);
                if ($parents === null) {
                    $this->warn('  '.$start->toDateString().' -> '.$cursor->toDateString().': could not be fetched; stopping this account');

                    break;
                }
                $children = $this->fetchChildren($api, $parents);
                if ($children === null) {
                    $this->warn('  '.$start->toDateString().' -> '.$cursor->toDateString().': child lines could not be fetched; stopping this account');

                    break;
                }

                $saved = $this->store($account, $parents, $children);
                $total += $saved;
                $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.count($parents).' after-sales orders, '.$saved.' rows');
                $cursor = $start->copy()->subSecond();
            }
        }

        $this->info('Done. '.$total.' return rows written.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, array<string, mixed>>|null parentAfterSalesSn => parent record; null when Temu refused
     */
    private function fetchParents(TemuApiService $api, Carbon $from, Carbon $to): ?array
    {
        $out = [];
        for ($page = 1; $page <= 200; $page++) {
            $res = $api->callOpenApi('bg.aftersales.parentaftersales.list.get', [
                'createAtStart' => $from->timestamp,
                'createAtEnd' => $to->timestamp,
                'pageSize' => 200,
                'pageNo' => $page,
            ], 60);
            if (empty($res['success'])) {
                $this->warn('  Temu: '.mb_substr((string) ($res['message'] ?? 'unknown error'), 0, 250));
                Log::error('Temu returns: parent list failed', ['message' => $res['message'] ?? null]);

                return null;
            }
            $result = (array) ($res['result'] ?? []);
            $data = (array) ($result['data'] ?? []);
            foreach ($data as $p) {
                if (! empty($p['parentAfterSalesSn'])) {
                    $out[(string) $p['parentAfterSalesSn']] = (array) $p;
                }
            }
            $totalCount = (int) ($result['total'] ?? 0);
            if (count($data) < 200 || ($totalCount > 0 && $page * 200 >= $totalCount)) {
                break;
            }
            usleep(300000);
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $parents
     * @return array<string, list<array<string, mixed>>>|null parentAfterSalesSn => child lines
     */
    private function fetchChildren(TemuApiService $api, array $parents): ?array
    {
        $out = [];
        foreach (array_chunk(array_keys($parents), 50) as $batch) {
            for ($page = 1; $page <= 50; $page++) {
                $res = $api->callOpenApi('bg.aftersales.aftersales.list.get', [
                    'parentAfterSalesSnList' => array_values($batch),
                    'pageSize' => 200,
                    'pageNo' => $page,
                ], 60);
                if (empty($res['success'])) {
                    $this->warn('  Temu: '.mb_substr((string) ($res['message'] ?? 'unknown error'), 0, 250));
                    Log::error('Temu returns: child list failed', ['message' => $res['message'] ?? null]);

                    return null;
                }
                $result = (array) ($res['result'] ?? []);
                $data = (array) ($result['data'] ?? []);
                foreach ($data as $c) {
                    $out[(string) ($c['parentAfterSalesSn'] ?? '')][] = (array) $c;
                }
                $totalCount = (int) ($result['total'] ?? 0);
                if (count($data) < 200 || ($totalCount > 0 && $page * 200 >= $totalCount)) {
                    break;
                }
            }
            usleep(300000);
        }

        return $out;
    }

    private function toDate(mixed $v): ?string
    {
        if (! is_numeric($v) || (float) $v <= 0) {
            return null;
        }
        $n = (float) $v;
        if ($n > 1e12) {
            $n /= 1000;
        }

        return Carbon::createFromTimestamp((int) $n)->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, array<string, mixed>>  $parents
     * @param  array<string, list<array<string, mixed>>>  $children
     */
    private function store(string $account, array $parents, array $children): int
    {
        $now = now();
        $batch = [];

        foreach ($parents as $psn => $p) {
            $status = self::STATUS[(int) ($p['parentAfterSalesStatus'] ?? 0)] ?? (isset($p['parentAfterSalesStatus']) ? 'Status '.$p['parentAfterSalesStatus'] : null);
            $type = self::TYPE[(int) ($p['afterSalesType'] ?? 0)] ?? null;
            $date = $this->toDate($p['createAt'] ?? null);
            $orderSn = (string) ($p['parentOrderSn'] ?? '');

            $lines = $children[$psn] ?? [];
            if ($lines === []) {
                $lines = [[]]; // keep the return even when the child lines are not available
            }

            foreach ($lines as $c) {
                $sku = '';
                $skuId = (string) ($c['productSkuId'] ?? $c['skuId'] ?? '');
                foreach ((array) ($c['productList'] ?? []) as $prod) {
                    if (! empty($prod['extCode'])) {
                        $sku = trim((string) $prod['extCode']);
                        $skuId = (string) ($prod['productSkuId'] ?? $skuId);
                        break;
                    }
                }
                $returnId = (string) ($c['afterSalesSn'] ?? $psn);
                $hash = sha1($account.'|'.$returnId.'|'.$skuId);

                $batch[$hash] = [
                    'row_hash' => $hash,
                    'account' => $account,
                    'return_id' => mb_substr($returnId, 0, 64),
                    'return_date' => $date,
                    'order_sn' => null,
                    'parent_order_sn' => $orderSn !== '' ? mb_substr($orderSn, 0, 64) : null,
                    'sku_id' => $skuId !== '' ? mb_substr($skuId, 0, 64) : null,
                    'sku' => $sku !== '' ? mb_substr($sku, 0, 128) : null,
                    'quantity' => max(1, (int) ($c['applyAfterSalesGoodsNumber'] ?? 1)),
                    'reason' => $type,
                    'status' => $status ? mb_substr($status, 0, 80) : null,
                    'refund_amount' => null,
                    'raw_json' => json_encode(['parent' => $p, 'child' => $c], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 300) as $chunk) {
            DB::table('temu_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'parent_order_sn', 'sku_id', 'sku', 'quantity', 'reason', 'status', 'raw_json', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
