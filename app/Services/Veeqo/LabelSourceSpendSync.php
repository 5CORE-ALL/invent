<?php

namespace App\Services\Veeqo;

use App\Models\VeeqoBillingShipment;
use App\Models\VeeqoChargeback;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies label purchases that were not bought in Veeqo into veeqo_billing_shipments.
 *
 * Shopify and GoShippo come from the bill / transaction CSVs already stored on
 * veeqo_chargebacks. 4Seller (and its GOFO labels) come from the 4Seller order upload.
 * ShipStation and the GoShippo API are filled by their own syncs, which call upsert().
 */
class LabelSourceSpendSync
{
    public const SOURCES = ['Veeqo', 'Shopify', 'ShipStation', 'GOFO', '4Seller', 'GoShippo'];

    public function syncLocal(): array
    {
        if (! $this->ready()) {
            return ['shopify' => 0, 'goshippo' => 0, 'fourseller' => 0];
        }

        return [
            'shopify' => $this->syncShopify(),
            'goshippo' => $this->syncGoShippoCsv(),
            'fourseller' => $this->syncFourSeller(),
        ];
    }

    public function ready(): bool
    {
        return Schema::hasTable('veeqo_billing_shipments')
            && Schema::hasColumn('veeqo_billing_shipments', 'label_source')
            && Schema::hasColumn('veeqo_billing_shipments', 'external_key');
    }

    public function syncShopify(): int
    {
        if (! $this->ready() || ! Schema::hasTable('veeqo_chargebacks')) {
            return 0;
        }

        $saved = 0;
        VeeqoChargeback::query()
            ->where('source', 'shopify_csv')
            ->whereIn('description', [
                PlatformChargebackCsvImport::SHOPIFY_LABEL,
                PlatformChargebackCsvImport::SHOPIFY_ADJUSTMENT,
            ])
            ->orderBy('id')
            ->chunkById(400, function ($rows) use (&$saved) {
                $batch = [];
                foreach ($rows as $row) {
                    $mapped = self::fromChargeback($row, 'Shopify');
                    if ($mapped !== null) {
                        $batch[] = $mapped;
                    }
                }
                $saved += $this->upsert($batch);
            });

        return $saved;
    }

    public function syncGoShippoCsv(): int
    {
        if (! $this->ready() || ! Schema::hasTable('veeqo_chargebacks')) {
            return 0;
        }

        $saved = 0;
        VeeqoChargeback::query()
            ->where('source', 'shippo_csv')
            ->orderBy('id')
            ->chunkById(400, function ($rows) use (&$saved) {
                $batch = [];
                foreach ($rows as $row) {
                    $mapped = self::fromChargeback($row, 'GoShippo');
                    if ($mapped !== null) {
                        $batch[] = $mapped;
                    }
                }
                $saved += $this->upsert($batch);
            });

        return $saved;
    }

    public function syncFourSeller(): int
    {
        if (! $this->ready() || ! Schema::hasTable('fourseller_orders')) {
            return 0;
        }

        $saved = 0;
        $last = '';
        do {
            $orders = DB::table('fourseller_orders')
                ->where('order_number', '>', $last)
                ->groupBy('order_number')
                ->orderBy('order_number')
                ->limit(300)
                ->get([
                    'order_number',
                    DB::raw('MAX(platform) as platform'),
                    DB::raw('MAX(shop_name) as shop_name'),
                    DB::raw('MAX(platform_order_status) as platform_order_status'),
                    DB::raw('MAX(create_time) as create_time'),
                    DB::raw('MAX(shipped_time) as shipped_time'),
                    DB::raw('MAX(tracking_no) as tracking_no'),
                    DB::raw('MAX(shipping_service) as shipping_service'),
                    DB::raw('MAX(fulfilment_type) as fulfilment_type'),
                    DB::raw('MAX(shipping_warehouse) as shipping_warehouse'),
                    DB::raw('MAX(weight) as weight'),
                    DB::raw('MAX(weight_unit) as weight_unit'),
                    DB::raw('MAX(zip_code) as zip_code'),
                    DB::raw('MAX(total_shipping_fee) as total_shipping_fee'),
                    DB::raw('MAX(logistics_shipping_fee) as logistics_shipping_fee'),
                    DB::raw('MAX(order_total) as order_total'),
                    DB::raw('MAX(subtotal) as subtotal'),
                    DB::raw('MAX(currency) as currency'),
                ]);
            if ($orders->isEmpty()) {
                break;
            }
            $last = (string) $orders->last()->order_number;
            $numbers = $orders->pluck('order_number')->map(fn ($n) => (string) $n)->all();
            $lines = DB::table('fourseller_orders')
                ->whereIn('order_number', $numbers)
                ->get(['order_number', 'stock_sku', 'shop_sku', 'quantity']);
            $byOrder = [];
            foreach ($lines as $line) {
                $byOrder[(string) $line->order_number][] = $line;
            }
            $batch = [];
            foreach ($orders as $order) {
                $mapped = self::fromFourSeller($order, $byOrder[(string) $order->order_number] ?? []);
                if ($mapped !== null) {
                    $batch[] = $mapped;
                }
            }
            $saved += $this->upsert($batch);
        } while ($orders->count() === 300);

        return $saved;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function upsert(array $rows): int
    {
        if ($rows === [] || ! $this->ready()) {
            return 0;
        }

        $hasLines = Schema::hasColumn('veeqo_billing_shipments', 'order_lines');
        $hasZip = Schema::hasColumn('veeqo_billing_shipments', 'customer_zip');
        $now = now()->format('Y-m-d H:i:s');
        $prepared = [];
        foreach ($rows as $row) {
            if (! $hasLines) {
                unset($row['order_lines']);
            }
            if (! $hasZip) {
                unset($row['customer_zip']);
            }
            $row['created_at'] = $row['created_at'] ?? $now;
            $row['updated_at'] = $now;
            $prepared[] = $row;
        }

        $update = array_values(array_diff(array_keys($prepared[0]), ['external_key', 'created_at']));
        foreach (array_chunk($prepared, 200) as $chunk) {
            VeeqoBillingShipment::query()->upsert($chunk, ['external_key'], $update);
        }

        return count($prepared);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fromChargeback(object $row, string $source): ?array
    {
        if ($row->total_amount === null || ! is_numeric($row->total_amount)) {
            return null;
        }
        $spent = round(-1 * (float) $row->total_amount, 2);
        $description = (string) ($row->description ?? '');
        $type = strtoupper((string) ($row->transaction_type ?? ''));
        $isSurcharge = $description === PlatformChargebackCsvImport::SHOPIFY_ADJUSTMENT
            || $description === PlatformChargebackCsvImport::SHIPPO_SURCHARGE
            || $type === 'LABEL_SURCHARGE';
        $tracking = $source === 'GoShippo' ? self::clip($row->item_types ?? null, 100) : null;
        $prefix = $source === 'GoShippo' ? 'goshippo' : 'shopify';
        $key = $prefix.':'.(string) ($row->transaction_id ?? '');
        if (strlen($key) < strlen($prefix) + 2) {
            return null;
        }

        return self::blank($source, $key, [
            'order_number' => self::clip($row->order_number ?? null, 100),
            'order_status' => self::clip($row->transaction_status ?? null, 50),
            'channel_name' => $source === 'Shopify' ? 'Shopify' : 'GoShippo',
            'shipment_created_at' => self::date($row->posted_at ?? null),
            'carrier_name' => self::clip($row->carrier ?? null, 255),
            'sub_carrier_id' => self::clip($row->carrier ?? null, 100),
            'service_name' => self::clip($row->service ?? null, 255),
            'tracking_number' => $tracking,
            'label_cost' => $isSurcharge ? 0 : $spent,
            'surcharge_total' => $isSurcharge ? $spent : 0,
            'total_cost' => $spent,
            'label_currency' => self::clip($row->currency ?? 'USD', 10) ?: 'USD',
            'provider_type' => $source,
        ]);
    }

    /**
     * @param  list<object>  $lines
     * @return array<string, mixed>|null
     */
    public static function fromFourSeller(object $order, array $lines): ?array
    {
        $number = trim((string) ($order->order_number ?? ''));
        if ($number === '') {
            return null;
        }
        $fee = is_numeric($order->logistics_shipping_fee ?? null) ? round((float) $order->logistics_shipping_fee, 2) : null;
        $tracking = self::clip($order->tracking_no ?? null, 100);
        if ($fee === null && ($tracking === null || $tracking === '')) {
            return null;
        }

        $skuQty = [];
        foreach ($lines as $line) {
            $sku = trim((string) ($line->stock_sku ?? ''));
            if ($sku === '') {
                $sku = trim((string) ($line->shop_sku ?? ''));
            }
            if ($sku === '') {
                continue;
            }
            $qty = (int) ($line->quantity ?? 0);
            $skuQty[$sku] = ($skuQty[$sku] ?? 0) + ($qty < 1 ? 1 : $qty);
        }
        $orderLines = [];
        foreach ($skuQty as $sku => $qty) {
            $orderLines[] = ['sku' => $sku, 'qty' => $qty];
        }

        $gofo = self::isGofo($order->shipping_service ?? null, $order->fulfilment_type ?? null, $tracking);
        $carrier = $gofo ? 'GOFO' : self::clip($order->shipping_service ?? $order->fulfilment_type ?? null, 255);
        $paid = is_numeric($order->total_shipping_fee ?? null) ? round((float) $order->total_shipping_fee, 2) : null;

        return self::blank('4Seller', '4seller:'.$number, [
            'order_number' => self::clip($number, 100),
            'order_status' => self::clip($order->platform_order_status ?? null, 50),
            'channel_name' => self::clip($order->shop_name ?? $order->platform ?? null, 255),
            'channel_type' => self::clip($order->platform ?? null, 100),
            'warehouse_name' => self::clip($order->shipping_warehouse ?? null, 255),
            'order_created_at' => self::date($order->create_time ?? null),
            'order_shipped_at' => self::date($order->shipped_time ?? null),
            'shipment_created_at' => self::date($order->shipped_time ?? $order->create_time ?? null),
            'carrier_name' => $carrier,
            'sub_carrier_id' => $gofo ? 'GOFO' : self::clip($order->shipping_service ?? null, 100),
            'service_name' => self::clip($order->shipping_service ?? null, 255),
            'service_carrier_name' => $gofo ? 'GOFO' : null,
            'tracking_number' => $tracking,
            'tracking_status' => self::clip($order->platform_order_status ?? null, 50),
            'label_cost' => $fee,
            'total_cost' => $fee,
            'label_currency' => self::clip($order->currency ?? null, 10),
            'shipment_weight' => is_numeric($order->weight ?? null) ? round((float) $order->weight, 4) : null,
            'weight_unit' => self::clip($order->weight_unit ?? null, 20),
            'order_total_price' => is_numeric($order->order_total ?? null) ? round((float) $order->order_total, 2) : null,
            'order_subtotal_price' => is_numeric($order->subtotal ?? null) ? round((float) $order->subtotal, 2) : null,
            'order_delivery_cost' => $paid,
            'order_currency' => self::clip($order->currency ?? null, 10),
            'line_item_count' => count($orderLines),
            'skus' => $orderLines === [] ? null : mb_substr(implode(', ', array_column($orderLines, 'sku')), 0, 1000),
            'order_lines' => $orderLines === [] ? null : json_encode($orderLines),
            'customer_zip' => self::clip($order->zip_code ?? null, 20),
            'provider_type' => $gofo ? 'GOFO' : '4Seller',
        ]);
    }

    public static function isGofo(mixed $service, mixed $type, mixed $tracking): bool
    {
        $hay = strtolower(trim((string) $service.' '.$type.' '.$tracking));
        $track = strtoupper(trim((string) $tracking));

        return str_contains($hay, 'gofo') || str_starts_with($track, 'GFUS');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function blank(string $source, string $key, array $overrides): array
    {
        return array_merge([
            'shipment_id' => null,
            'order_id' => 0,
            'label_source' => $source,
            'external_key' => mb_substr($key, 0, 160),
            'surcharge_total' => 0,
            'carrier_fee_total' => 0,
            'provider_type' => $source,
        ], $overrides, [
            'label_source' => $source,
            'external_key' => mb_substr($key, 0, 160),
        ]);
    }

    private static function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
