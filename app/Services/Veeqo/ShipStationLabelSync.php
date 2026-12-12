<?php

namespace App\Services\Veeqo;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Label purchases from ShipStation's shipments list (shipmentCost is what was billed).
 */
class ShipStationLabelSync
{
    public function isConfigured(): bool
    {
        return $this->key() !== '' && $this->secret() !== '';
    }

    public function sync(int $days = 365): int
    {
        if (! $this->isConfigured() || ! app(LabelSourceSpendSync::class)->ready()) {
            return 0;
        }

        $saved = 0;
        $page = 1;
        $pages = 1;
        $start = now()->subDays(max(1, $days))->toDateString();
        $end = now()->toDateString();

        do {
            $response = Http::withBasicAuth($this->key(), $this->secret())
                ->timeout(60)
                ->acceptJson()
                ->get($this->base().'/shipments', [
                    'shipDateStart' => $start,
                    'shipDateEnd' => $end,
                    'pageSize' => 500,
                    'page' => $page,
                    'includeShipmentItems' => 'true',
                ]);
            if (! $response->successful()) {
                Log::warning('ShipStation label sync failed', ['status' => $response->status(), 'page' => $page]);

                break;
            }
            $json = $response->json();
            $pages = max(1, (int) ($json['pages'] ?? 1));
            $batch = [];
            foreach ((array) ($json['shipments'] ?? []) as $shipment) {
                if (! is_array($shipment) || ! empty($shipment['voided'])) {
                    continue;
                }
                $mapped = $this->row($shipment);
                if ($mapped !== null) {
                    $batch[] = $mapped;
                }
            }
            $saved += app(LabelSourceSpendSync::class)->upsert($batch);
            $page++;
        } while ($page <= $pages && $page <= 100);

        return $saved;
    }

    /**
     * @param  array<string, mixed>  $shipment
     * @return array<string, mixed>|null
     */
    private function row(array $shipment): ?array
    {
        $id = trim((string) ($shipment['shipmentId'] ?? ''));
        if ($id === '') {
            return null;
        }
        $cost = is_numeric($shipment['shipmentCost'] ?? null) ? round((float) $shipment['shipmentCost'], 2) : null;
        $insurance = is_numeric($shipment['insuranceCost'] ?? null) ? round((float) $shipment['insuranceCost'], 2) : 0.0;
        if ($cost === null && $insurance <= 0) {
            return null;
        }
        $spent = round((float) $cost + $insurance, 2);
        $lines = [];
        foreach ((array) ($shipment['shipmentItems'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (int) ($item['quantity'] ?? 1);
            $lines[] = ['sku' => $sku, 'qty' => $qty < 1 ? 1 : $qty];
        }
        $carrier = trim((string) ($shipment['carrierCode'] ?? ''));
        $zip = trim((string) ($shipment['shipTo']['postalCode'] ?? ''));
        $weight = is_array($shipment['weight'] ?? null) ? $shipment['weight'] : [];

        return LabelSourceSpendSync::blank('ShipStation', 'shipstation:'.$id, [
            'order_number' => $this->clip($shipment['orderNumber'] ?? null, 100),
            'channel_name' => 'ShipStation',
            'shipment_created_at' => $this->date($shipment['shipDate'] ?? $shipment['createDate'] ?? null),
            'order_shipped_at' => $this->date($shipment['shipDate'] ?? null),
            'carrier_name' => $this->clip($carrier, 255),
            'sub_carrier_id' => $this->clip($carrier, 100),
            'service_name' => $this->clip($shipment['serviceCode'] ?? null, 255),
            'tracking_number' => $this->clip($shipment['trackingNumber'] ?? null, 100),
            'label_cost' => $spent,
            'total_cost' => $spent,
            'label_currency' => 'USD',
            'shipment_weight' => is_numeric($weight['value'] ?? null) ? round((float) $weight['value'], 4) : null,
            'weight_unit' => $this->clip($weight['units'] ?? null, 20),
            'line_item_count' => count($lines),
            'skus' => $lines === [] ? null : mb_substr(implode(', ', array_column($lines, 'sku')), 0, 1000),
            'order_lines' => $lines === [] ? null : json_encode($lines),
            'customer_zip' => $zip === '' ? null : mb_substr($zip, 0, 20),
            'provider_type' => 'ShipStation',
        ]);
    }

    private function key(): string
    {
        return trim((string) config('services.shipstation.api_key', ''));
    }

    private function secret(): string
    {
        return trim((string) config('services.shipstation.api_secret', ''));
    }

    private function base(): string
    {
        return rtrim((string) config('services.shipstation.api_base', 'https://ssapi.shipstation.com'), '/');
    }

    private function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function date(mixed $value): ?string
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
