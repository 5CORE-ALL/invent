<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copies Dim Wt CTN carton quantity onto the Business 5 Core store by SKU.
 */
class StoreCartonQtySync
{
    /** @var array<string, int|null> */
    private static array $pending = [];

    private static bool $batching = false;

    public function __construct(private Business5CoreB2bApiService $store) {}

    public static function normalizeSku(?string $sku): string
    {
        $sku = str_replace("\u{00a0}", ' ', (string) $sku);
        $sku = preg_replace('/\s+/u', ' ', trim($sku)) ?? trim($sku);

        return $sku;
    }

    public static function skuKey(?string $sku): string
    {
        return strtoupper(self::normalizeSku($sku));
    }

    public static function normalizeQty(mixed $qty): ?int
    {
        if ($qty === null || $qty === '') {
            return null;
        }

        if (is_string($qty)) {
            $qty = trim($qty);
            if ($qty === '' || ! is_numeric($qty)) {
                return null;
            }
        }

        if (! is_numeric($qty)) {
            return null;
        }

        return max(0, (int) round((float) $qty));
    }

    public static function qtyFromValues(mixed $values): ?int
    {
        if (is_string($values)) {
            $values = json_decode($values, true);
        }

        if (! is_array($values) || ! array_key_exists('ctn_qty', $values)) {
            return null;
        }

        return self::normalizeQty($values['ctn_qty']);
    }

    public static function isParentSku(string $sku): bool
    {
        return str_starts_with(strtoupper($sku), 'PARENT');
    }

    public static function beginBatch(): void
    {
        self::$batching = true;
    }

    public static function record(string $sku, ?int $qty): void
    {
        $sku = self::normalizeSku($sku);

        if ($sku === '' || self::isParentSku($sku)) {
            return;
        }

        if (self::$batching) {
            self::$pending[$sku] = $qty;

            return;
        }

        dispatch(function () use ($sku, $qty) {
            try {
                app(self::class)->pushOne($sku, $qty);
            } catch (Throwable $e) {
                Log::warning('Store carton qty push failed: '.$e->getMessage());
            }
        })->afterResponse();
    }

    public static function flushBatch(): void
    {
        self::$batching = false;
        $pending = self::$pending;
        self::$pending = [];

        if ($pending === []) {
            return;
        }

        try {
            app(self::class)->pushItems($pending);
        } catch (Throwable $e) {
            Log::warning('Store carton qty batch failed: '.$e->getMessage());
        }
    }

    public function pushOne(string $sku, ?int $qty): bool
    {
        $stats = ['pushed' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        $this->flushBatchItems([['sku' => $sku, 'carton_qty' => $qty]], $stats);

        return $stats['pushed'] > 0;
    }

    /**
     * @param  array<string, int|null>  $items
     * @return array{pushed:int,unchanged:int,skipped:int,failed:int}
     */
    public function pushItems(array $items): array
    {
        $stats = ['pushed' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        $batch = [];

        foreach ($items as $sku => $qty) {
            $batch[] = ['sku' => $sku, 'carton_qty' => $qty];
            if (count($batch) >= 50) {
                $this->flushBatchItems($batch, $stats);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->flushBatchItems($batch, $stats);
        }

        return $stats;
    }

    /**
     * @return array{pushed:int,unchanged:int,skipped:int,failed:int}
     */
    public function syncAll(): array
    {
        if (! $this->store->isConfigured()) {
            throw new \RuntimeException('BUSINESS5CORE_B2B_API_URL and BUSINESS5CORE_B2B_API_KEY must be set.');
        }

        $stats = ['pushed' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        $storeQty = $this->storeQuantityMap();
        $batch = [];

        DB::table('product_master')
            ->select(['id', 'sku', 'Values'])
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(400, function ($rows) use (&$batch, &$stats, $storeQty) {
                foreach ($rows as $row) {
                    $sku = self::normalizeSku($row->sku ?? '');
                    if ($sku === '' || self::isParentSku($sku)) {
                        $stats['skipped']++;
                        continue;
                    }

                    $values = json_decode((string) ($row->Values ?? ''), true);
                    if (! is_array($values) || ! array_key_exists('ctn_qty', $values) || $values['ctn_qty'] === null || $values['ctn_qty'] === '') {
                        $stats['skipped']++;
                        continue;
                    }

                    $qty = self::normalizeQty($values['ctn_qty']);
                    if ($qty === null) {
                        $stats['skipped']++;
                        continue;
                    }

                    $key = self::skuKey($sku);
                    if (is_array($storeQty) && array_key_exists($key, $storeQty) && $storeQty[$key] === $qty) {
                        $stats['unchanged']++;
                        continue;
                    }

                    $batch[] = ['sku' => $sku, 'carton_qty' => $qty];
                    if (count($batch) >= 50) {
                        $this->flushBatchItems($batch, $stats);
                        $batch = [];
                    }
                }
            }, 'id');

        if ($batch !== []) {
            $this->flushBatchItems($batch, $stats);
        }

        return $stats;
    }

    /**
     * @return array<string, int|null>|null
     */
    private function storeQuantityMap(): ?array
    {
        $rows = $this->store->fetchCartonQuantityRows();
        if ($rows === null) {
            return null;
        }

        $map = [];
        foreach ($rows as $row) {
            $key = self::skuKey($row['sku'] ?? '');
            if ($key === '') {
                continue;
            }
            $map[$key] = self::normalizeQty($row['carton_qty'] ?? null);
        }

        return $map;
    }

    /**
     * @param  list<array{sku: string, carton_qty: int|null}>  $batch
     * @param  array{pushed:int,unchanged:int,skipped:int,failed:int}  $stats
     */
    private function flushBatchItems(array $batch, array &$stats): void
    {
        try {
            $response = $this->store->pushCartonQuantities($batch);
        } catch (Throwable $e) {
            $stats['failed'] += count($batch);
            Log::warning('Store carton qty push failed: '.$e->getMessage());

            return;
        }

        foreach ($response['results'] ?? [] as $result) {
            $status = (string) ($result['status'] ?? '');
            $message = (string) ($result['message'] ?? '');

            if ($status === 'updated') {
                $stats['pushed']++;
            } elseif (str_contains($message, 'No product')) {
                $stats['skipped']++;
            } else {
                $stats['failed']++;
            }
        }
    }
}
