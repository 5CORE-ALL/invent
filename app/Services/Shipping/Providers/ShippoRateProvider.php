<?php

namespace App\Services\Shipping\Providers;

/** GoShippo: rates for every carrier on the account, plus label purchase. */
class ShippoRateProvider extends RateProvider
{
    public function key(): string
    {
        return 'shippo';
    }

    public function label(): string
    {
        return 'Shippo';
    }

    public function isConfigured(): bool
    {
        return $this->token() !== '';
    }

    public function canBuy(): bool
    {
        return true;
    }

    public function quote(array $spec): array
    {
        $response = $this->client()->post($this->base().'/shipments/', [
            'address_from' => $this->address($spec['from']),
            'address_to' => $this->address($spec['to']),
            'parcels' => [[
                'length' => (string) $spec['length'], 'width' => (string) $spec['width'], 'height' => (string) $spec['height'],
                'distance_unit' => 'in', 'weight' => (string) self::oz($spec), 'mass_unit' => 'oz',
            ]],
            'async' => false,
        ]);
        if (! $response->successful()) {
            throw self::failure($response, 'Shippo');
        }
        $out = [];
        foreach ((array) $response->json('rates', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = self::money($row['amount'] ?? null);
            if ($amount === null) {
                continue;
            }
            $days = $row['estimated_days'] ?? null;
            $out[] = $this->rate((string) ($row['provider'] ?? ''), (string) ($row['servicelevel']['name'] ?? $row['servicelevel']['token'] ?? 'Service'), $amount, [
                'service_code' => (string) ($row['servicelevel']['token'] ?? ''),
                'currency' => (string) ($row['currency'] ?? 'USD'),
                'days' => is_numeric($days) ? (string) $days : null,
                'ref' => ['rate' => (string) ($row['object_id'] ?? '')],
            ]);
        }
        if ($out === []) {
            $msgs = array_map(static fn ($m) => is_array($m) ? (string) ($m['text'] ?? '') : (string) $m, (array) $response->json('messages', []));
            throw new \RuntimeException('Shippo returned no rates'.($msgs !== [] ? ': '.mb_substr(implode(' ', array_filter($msgs)), 0, 160) : '.'));
        }

        return $out;
    }

    public function purchase(array $spec, array $rate): array
    {
        $rateId = (string) ($rate['ref']['rate'] ?? '');
        if ($rateId === '') {
            throw new \RuntimeException('Shippo rate id missing.');
        }
        $response = $this->client()->post($this->base().'/transactions/', ['rate' => $rateId, 'label_file_type' => 'PDF', 'async' => false]);
        if (! $response->successful()) {
            throw self::failure($response, 'Shippo label');
        }
        $json = (array) $response->json();
        if (strtoupper((string) ($json['status'] ?? '')) !== 'SUCCESS') {
            $msgs = array_map(static fn ($m) => is_array($m) ? (string) ($m['text'] ?? '') : (string) $m, (array) ($json['messages'] ?? []));
            throw new \RuntimeException('Shippo did not issue the label: '.mb_substr(implode(' ', array_filter($msgs)) ?: (string) ($json['status'] ?? 'unknown'), 0, 200));
        }

        return [
            'tracking' => (string) ($json['tracking_number'] ?? ''),
            'label_url' => (string) ($json['label_url'] ?? '') ?: null,
            'label_base64' => null,
            'cost' => $rate['amount'] ?? null,
            'raw' => $json,
        ];
    }

    /** @return array<string, mixed> */
    private function address(array $a): array
    {
        return array_filter([
            'name' => $a['name'] ?? '', 'company' => $a['company'] ?? '', 'street1' => $a['street1'] ?? '', 'street2' => $a['street2'] ?? '',
            'city' => $a['city'] ?? '', 'state' => self::stateCode((string) ($a['state'] ?? '')), 'zip' => $a['zip'] ?? '',
            'country' => ($a['country'] ?? '') ?: 'US', 'phone' => $a['phone'] ?? '', 'email' => $a['email'] ?? '',
        ], static fn ($v) => $v !== '' && $v !== null);
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http(60)->withHeaders(['Authorization' => 'ShippoToken '.$this->token()]);
    }

    private function token(): string
    {
        return trim((string) config('services.goshippo.api_token'));
    }

    private function base(): string
    {
        return rtrim((string) config('services.goshippo.api_base', 'https://api.goshippo.com'), '/');
    }
}
