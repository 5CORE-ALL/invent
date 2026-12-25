<?php

namespace App\Services\Shipping\Providers;

use Illuminate\Support\Facades\Http;

/** ShipStation: rates for every carrier connected to the account, plus label purchase. */
class ShipStationRateProvider extends RateProvider
{
    public function key(): string
    {
        return 'shipstation';
    }

    public function label(): string
    {
        return 'ShipStation';
    }

    public function isConfigured(): bool
    {
        return $this->user() !== '' && $this->pass() !== '';
    }

    public function canBuy(): bool
    {
        return true;
    }

    public function quote(array $spec): array
    {
        $carriers = $this->client()->get($this->base().'/carriers');
        if (! $carriers->successful()) {
            throw self::failure($carriers, 'ShipStation carriers');
        }
        $codes = [];
        foreach ((array) $carriers->json() as $carrier) {
            if (is_array($carrier) && ! empty($carrier['code'])) {
                $codes[(string) $carrier['code']] = (string) ($carrier['name'] ?? $carrier['code']);
            }
        }
        if ($codes === []) {
            throw new \RuntimeException('ShipStation has no carriers connected.');
        }

        $user = $this->user();
        $pass = $this->pass();
        $base = $this->base();
        $responses = Http::pool(function ($pool) use ($codes, $spec, $user, $pass, $base) {
            foreach (array_keys($codes) as $code) {
                $pool->as($code)->withBasicAuth($user, $pass)->timeout(40)->acceptJson()
                    ->post($base.'/shipments/getrates', $this->ratePayload($code, $spec));
            }
        });

        $out = [];
        $errors = [];
        foreach ($codes as $code => $name) {
            $response = $responses[$code] ?? null;
            if (! $response instanceof \Illuminate\Http\Client\Response) {
                $errors[] = $name.': no answer';

                continue;
            }
            if (! $response->successful()) {
                $errors[] = $name.': '.mb_substr((string) ($response->json('ExceptionMessage') ?? $response->json('Message') ?? 'HTTP '.$response->status()), 0, 90);

                continue;
            }
            foreach ((array) $response->json() as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $amount = self::money(($row['shipmentCost'] ?? 0) + ($row['otherCost'] ?? 0));
                if ($amount === null) {
                    continue;
                }
                $out[] = $this->rate($name.' '.$code, (string) ($row['serviceName'] ?? $row['serviceCode'] ?? 'Service'), $amount, [
                    'service_code' => (string) ($row['serviceCode'] ?? ''),
                    'ref' => ['carrierCode' => $code, 'serviceCode' => (string) ($row['serviceCode'] ?? '')],
                ]);
            }
        }
        if ($out === [] && $errors !== []) {
            throw new \RuntimeException(implode(' | ', array_slice($errors, 0, 3)));
        }

        return $out;
    }

    public function purchase(array $spec, array $rate): array
    {
        $ref = is_array($rate['ref'] ?? null) ? $rate['ref'] : [];
        if (empty($ref['carrierCode']) || empty($ref['serviceCode'])) {
            throw new \RuntimeException('ShipStation rate is missing the carrier or service code.');
        }
        $from = $spec['from'];
        $to = $spec['to'];
        $body = [
            'carrierCode' => $ref['carrierCode'],
            'serviceCode' => $ref['serviceCode'],
            'packageCode' => 'package',
            'confirmation' => 'none',
            'shipDate' => now()->toDateString(),
            'weight' => ['value' => self::oz($spec), 'units' => 'ounces'],
            'dimensions' => $this->dimensions($spec),
            'shipFrom' => [
                'name' => $from['name'] ?: ($from['company'] ?: 'Shipping'), 'company' => $from['company'], 'street1' => $from['street1'], 'street2' => $from['street2'],
                'city' => $from['city'], 'state' => self::stateCode((string) $from['state']), 'postalCode' => $from['zip'], 'country' => $from['country'] ?: 'US', 'phone' => $from['phone'],
            ],
            'shipTo' => [
                'name' => $to['name'] ?: 'Customer', 'street1' => $to['street1'], 'street2' => $to['street2'], 'city' => $to['city'],
                'state' => self::stateCode((string) $to['state']), 'postalCode' => $to['zip'], 'country' => $to['country'] ?: 'US', 'phone' => $to['phone'],
                'residential' => (bool) ($to['residential'] ?? true),
            ],
            'testLabel' => false,
        ];
        $response = $this->client()->post($this->base().'/shipments/createlabel', $body);
        if (! $response->successful()) {
            throw self::failure($response, 'ShipStation label');
        }
        $json = (array) $response->json();

        return [
            'tracking' => (string) ($json['trackingNumber'] ?? ''),
            'label_url' => null,
            'label_base64' => is_string($json['labelData'] ?? null) ? $json['labelData'] : null,
            'cost' => self::money(($json['shipmentCost'] ?? 0) + ($json['insuranceCost'] ?? 0)),
            'raw' => array_diff_key($json, ['labelData' => 1]),
        ];
    }

    /** @return array<string, mixed> */
    private function ratePayload(string $carrierCode, array $spec): array
    {
        $to = $spec['to'];

        return [
            'carrierCode' => $carrierCode,
            'serviceCode' => null,
            'packageCode' => null,
            'fromPostalCode' => $spec['from']['zip'],
            'toState' => self::stateCode((string) $to['state']),
            'toCountry' => $to['country'] ?: 'US',
            'toPostalCode' => $to['zip'],
            'toCity' => $to['city'],
            'weight' => ['value' => self::oz($spec), 'units' => 'ounces'],
            'dimensions' => $this->dimensions($spec),
            'confirmation' => 'none',
            'residential' => (bool) ($to['residential'] ?? true),
        ];
    }

    /** @return array<string, mixed> */
    private function dimensions(array $spec): array
    {
        return ['units' => 'inches', 'length' => (float) $spec['length'], 'width' => (float) $spec['width'], 'height' => (float) $spec['height']];
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withBasicAuth($this->user(), $this->pass())->timeout(40)->acceptJson();
    }

    private function user(): string
    {
        return trim((string) config('services.shipstation.api_key'));
    }

    private function pass(): string
    {
        return trim((string) config('services.shipstation.api_secret'));
    }

    private function base(): string
    {
        return rtrim((string) config('services.shipstation.api_base', 'https://ssapi.shipstation.com'), '/');
    }
}
