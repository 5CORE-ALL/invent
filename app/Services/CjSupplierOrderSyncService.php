<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls CJ supplier self-shipping and dropshipping orders into cj_supplier_orders.
 */
class CjSupplierOrderSyncService
{
    private const STATUS = [
        1 => 'Pending',
        2 => 'Pending shipment',
        3 => 'Shipped out',
        4 => 'Completed',
        5 => 'Rejected',
        13 => 'Ended',
        14 => 'Out of stock',
    ];

    public function __construct(private readonly CjDropshippingApiService $api)
    {
    }

    /**
     * @return array{success: bool, message: string, fetched: int, imported: int}
     */
    public function sync(int $days = 90): array
    {
        if (! Schema::hasTable('cj_supplier_orders')) {
            return ['success' => false, 'message' => 'The cj_supplier_orders table is missing. Run php artisan migrate.', 'fetched' => 0, 'imported' => 0];
        }
        if (! $this->api->isSupplierConfigured()) {
            return [
                'success' => false,
                'message' => 'CJ supplier API token is not configured. Add CJDROPSHIPPING_SUPPLIER_TOKEN to .env. The connected buyer key cannot read these sales.',
                'fetched' => 0,
                'imported' => 0,
            ];
        }

        $begin = (int) (now()->subDays(max(1, $days))->timestamp * 1000);
        $end = (int) (now()->timestamp * 1000);
        $fetched = 0;
        $imported = 0;

        try {
            foreach (['self' => 'listSelfShippingOrders', 'drop' => 'listDropshippingOrders'] as $kind => $method) {
                $page = 1;
                do {
                    $result = $this->api->{$method}($page, 100, [
                        'beginDate' => $begin,
                        'EndDate' => $end,
                    ]);
                    $list = $result['list'];
                    $fetched += count($list);
                    foreach ($list as $row) {
                        $imported += $this->upsertOrder(is_array($row) ? $row : [], $kind);
                    }
                    $more = count($list) >= 100 && $fetched < max($result['total'], $fetched + 1);
                    $page++;
                    if ($more) {
                        usleep(400000);
                    }
                } while ($more && $page <= 50);
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'fetched' => $fetched,
                'imported' => $imported,
            ];
        }

        return [
            'success' => true,
            'message' => "CJ supplier API synced {$imported} sales lines from {$fetched} orders.",
            'fetched' => $fetched,
            'imported' => $imported,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function upsertOrder(array $row, string $kind): int
    {
        $orderNumber = trim((string) ($row['orderNumber'] ?? ''));
        if ($orderNumber === '') {
            return 0;
        }

        $products = is_array($row['productDetailList'] ?? null) ? $row['productDetailList'] : [];
        if ($products === []) {
            $products = [[]];
        }

        $statusCode = (int) ($row['deliverStatus'] ?? 0);
        $status = self::STATUS[$statusCode] ?? (string) ($row['deliverStatus'] ?? '');
        $now = now();
        $saved = 0;

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            $cjSku = trim((string) ($product['productSku'] ?? ''));
            $sku = trim((string) ($product['threeSku'] ?? ''));
            if ($sku === '') {
                $sku = trim((string) ($product['itemNo'] ?? ''));
            }
            if ($sku === '') {
                $sku = $cjSku;
            }
            $qty = (int) ($product['productNum'] ?? 0);
            if ($qty <= 0) {
                $qty = 1;
            }
            $supply = is_numeric($product['supplierPrice'] ?? null) ? (float) $product['supplierPrice'] : 0.0;
            $sell = is_numeric($product['productPrice'] ?? null) ? (float) $product['productPrice'] : 0.0;
            $unit = $supply > 0 ? $supply : $sell;
            $sale = round($unit * $qty, 2);

            $record = [
                'cj_order_number' => mb_substr($orderNumber, 0, 60),
                'status' => $status !== '' ? mb_substr($status, 0, 60) : null,
                'store_type' => $this->clip($row['platform'] ?? $kind, 40),
                'created_at_source' => $this->msDate($row['createAt'] ?? null),
                'paid_at' => $this->msDate($row['payTime'] ?? null),
                'logistic_name' => $this->clip($row['logistics'] ?? null, 80),
                'track_number' => $this->clip($row['freightId'] ?? null, 80),
                'order_amount' => $sale > 0 ? $sale : null,
                'product_name' => $this->clip($product['productName'] ?? null, 500),
                'cj_sku' => $this->clip($cjSku !== '' ? $cjSku : null, 80),
                'sku' => $this->clip($sku !== '' ? $sku : null, 200),
                'quantity' => $qty,
                'item_price' => $unit > 0 ? round($unit, 2) : null,
                'sale_amount' => $sale > 0 ? $sale : null,
                'remark' => $kind === 'drop' ? 'dropshipping' : 'self-shipping',
                'uploaded_at' => $now,
                'updated_at' => $now,
            ];

            $existing = DB::table('cj_supplier_orders')
                ->where('cj_order_number', $record['cj_order_number'])
                ->where(function ($q) use ($record) {
                    $q->where('cj_sku', $record['cj_sku'])->orWhere('sku', $record['sku']);
                })
                ->first();
            if ($existing) {
                DB::table('cj_supplier_orders')->where('id', $existing->id)->update($record);
            } else {
                $record['created_at'] = $now;
                DB::table('cj_supplier_orders')->insert($record);
            }
            $saved++;
        }

        return $saved;
    }

    private function msDate(mixed $value): ?string
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            return null;
        }
        $seconds = ((float) $value) > 20000000000 ? ((float) $value) / 1000 : (float) $value;

        return Carbon::createFromTimestamp((int) $seconds)->format('Y-m-d H:i:s');
    }

    private function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
