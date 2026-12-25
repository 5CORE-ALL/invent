<?php

namespace App\Services\Shipping\Providers;

use App\Services\VeeqoApiService;

/** Rates (and labels) for every carrier connected inside Veeqo. Needs a Veeqo allocation, so only for Veeqo orders. */
class VeeqoRateProvider extends RateProvider
{
    public function __construct(private VeeqoApiService $api) {}

    public function key(): string
    {
        return 'veeqo';
    }

    public function label(): string
    {
        return 'Veeqo';
    }

    public function isConfigured(): bool
    {
        return $this->api->isConfigured();
    }

    public function canBuy(): bool
    {
        return true;
    }

    public function quote(array $spec): array
    {
        $allocation = (int) ($spec['allocation_id'] ?? 0);
        if ($allocation <= 0) {
            throw new \RuntimeException('Needs a Veeqo order (quick quotes have no allocation).');
        }
        $res = $this->api->request('GET', '/shipping/rates/'.$allocation, ['from_allocation_package' => 'true']);
        if (empty($res['ok'])) {
            throw new \RuntimeException('Veeqo: '.($res['msg'] ?? 'could not get rates'));
        }
        $data = $res['data'] ?? [];
        $list = is_array($data) && array_is_list($data) ? $data : (array) ($data['rates'] ?? $data['data'] ?? []);

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = self::money($row['total_net_charge'] ?? $row['total_rate'] ?? $row['rate'] ?? $row['base_rate'] ?? $row['price'] ?? null);
            if ($amount === null) {
                continue;
            }
            $carrier = (string) ($row['sub_carrier_id'] ?? $row['service_carrier'] ?? $row['carrier'] ?? $row['carrier_name'] ?? '');
            $title = trim((string) ($row['title'] ?? $row['service_name'] ?? $row['name'] ?? $row['service_type'] ?? 'Service'));
            $days = $row['delivery_days'] ?? $row['estimated_days'] ?? $row['transit_days'] ?? null;
            $out[] = $this->rate($carrier !== '' ? $carrier : $title, $title, $amount, [
                'service_code' => (string) ($row['service_type'] ?? ''),
                'days' => is_numeric($days) ? (string) $days : (is_string($days) && $days !== '' ? $days : null),
                'ref' => $row,
            ]);
        }

        return $out;
    }

    public function purchase(array $spec, array $rate): array
    {
        $allocation = (int) ($spec['allocation_id'] ?? 0);
        $raw = is_array($rate['ref'] ?? null) ? $rate['ref'] : [];
        if ($allocation <= 0 || $raw === []) {
            throw new \RuntimeException('Veeqo needs the order allocation and the quoted rate.');
        }
        $shipment = ['allocation_id' => $allocation];
        foreach (['carrier_id', 'remote_shipment_id', 'service_type', 'service_carrier', 'sub_carrier_id', 'base_rate', 'total_net_charge', 'payment_method_id', 'rate_id', 'currency', 'label_format'] as $field) {
            if (array_key_exists($field, $raw) && $raw[$field] !== null && $raw[$field] !== '') {
                $shipment[$field] = $raw[$field];
            }
        }
        $shipment['notify_customer'] = false;
        $carrier = (string) ($raw['carrier'] ?? $raw['service_carrier'] ?? '');

        $res = $this->api->request('POST', '/shipping/shipments', ['carrier' => $carrier, 'shipment' => $shipment]);
        if (empty($res['ok'])) {
            throw new \RuntimeException('Veeqo: '.($res['msg'] ?? 'label purchase failed'));
        }
        $data = is_array($res['data'] ?? null) ? $res['data'] : [];
        $tracking = $data['tracking_number']['tracking_number'] ?? $data['tracking_number'] ?? $data['shipment']['tracking_number']['tracking_number'] ?? '';
        $label = $data['label_url'] ?? $data['outbound_label_url'] ?? $data['shipment']['label_url'] ?? $data['shipment']['outbound_label_url'] ?? null;

        return [
            'tracking' => is_array($tracking) ? '' : (string) $tracking,
            'label_url' => is_string($label) && $label !== '' ? $label : null,
            'label_base64' => null,
            'cost' => $rate['amount'] ?? null,
            'raw' => $data,
        ];
    }
}
