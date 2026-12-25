<?php

namespace App\Services\Shipping\Providers;

/** UPS Rating API (direct from UPS). Needs the UPS account (shipper) number. Quote only. */
class UpsRateProvider extends RateProvider
{
    private const SERVICES = [
        '01' => ['UPS Next Day Air', '1'], '02' => ['UPS 2nd Day Air', '2'], '03' => ['UPS Ground', '1-5'],
        '12' => ['UPS 3 Day Select', '3'], '13' => ['UPS Next Day Air Saver', '1'], '14' => ['UPS Next Day Air Early', '1'],
        '59' => ['UPS 2nd Day Air A.M.', '2'], '11' => ['UPS Standard', '1-5'], '65' => ['UPS Saver', '1-3'],
        '07' => ['UPS Worldwide Express', null], '08' => ['UPS Worldwide Expedited', null], '54' => ['UPS Worldwide Express Plus', null],
    ];

    public function key(): string
    {
        return 'ups';
    }

    public function label(): string
    {
        return 'UPS API';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.ups.client_id')) !== ''
            && trim((string) config('services.ups.client_secret')) !== ''
            && trim((string) config('services.label_studio.ups_account')) !== '';
    }

    public function quote(array $spec): array
    {
        $account = trim((string) config('services.label_studio.ups_account'));
        $base = rtrim((string) config('services.ups.api_base', 'https://onlinetools.ups.com'), '/');
        $from = $spec['from'];
        $to = $spec['to'];
        $addr = static fn (array $a) => array_filter([
            'AddressLine' => array_values(array_filter([(string) ($a['street1'] ?? ''), (string) ($a['street2'] ?? '')])),
            'City' => (string) ($a['city'] ?? ''),
            'StateProvinceCode' => self::stateCode((string) ($a['state'] ?? '')),
            'PostalCode' => (string) ($a['zip'] ?? ''),
            'CountryCode' => ($a['country'] ?? '') ?: 'US',
        ], static fn ($v) => $v !== '' && $v !== []);

        $toAddress = $addr($to);
        if ($to['residential'] ?? true) {
            $toAddress['ResidentialAddressIndicator'] = '';
        }
        $body = ['RateRequest' => [
            'Request' => ['RequestOption' => 'Shop'],
            'Shipment' => [
                'Shipper' => ['Name' => $from['company'] ?: 'Shipper', 'ShipperNumber' => $account, 'Address' => $addr($from)],
                'ShipTo' => ['Name' => $to['name'] ?: 'Customer', 'Address' => $toAddress],
                'ShipFrom' => ['Name' => $from['company'] ?: 'Shipper', 'Address' => $addr($from)],
                'PaymentDetails' => ['ShipmentCharge' => [['Type' => '01', 'BillShipper' => ['AccountNumber' => $account]]]],
                'ShipmentRatingOptions' => ['NegotiatedRatesIndicator' => ''],
                'Package' => [[
                    'PackagingType' => ['Code' => '02'],
                    'Dimensions' => ['UnitOfMeasurement' => ['Code' => 'IN'], 'Length' => (string) $spec['length'], 'Width' => (string) $spec['width'], 'Height' => (string) $spec['height']],
                    'PackageWeight' => ['UnitOfMeasurement' => ['Code' => 'LBS'], 'Weight' => (string) max(0.1, round(self::lb($spec), 1))],
                ]],
            ],
        ]];

        $resp = $this->http(45)->withToken($this->token($base))->withHeaders(['transId' => bin2hex(random_bytes(8)), 'transactionSrc' => 'inventory'])
            ->asJson()->post($base.'/api/rating/v2409/Shop', $body);
        if (! $resp->successful()) {
            throw self::failure($resp, 'UPS');
        }
        $rated = $resp->json('RateResponse.RatedShipment') ?? [];
        if (is_array($rated) && ! array_is_list($rated)) {
            $rated = [$rated];
        }
        $out = [];
        foreach ((array) $rated as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = (string) ($row['Service']['Code'] ?? '');
            $amount = self::money($row['NegotiatedRateCharges']['TotalCharge'] ?? $row['TotalCharges'] ?? null);
            if ($amount === null) {
                continue;
            }
            [$name, $days] = self::SERVICES[$code] ?? ['UPS service '.$code, null];
            $gd = $row['GuaranteedDelivery']['BusinessDaysInTransit'] ?? null;
            $out[] = $this->rate('ups', $name, $amount, [
                'service_code' => $code,
                'days' => is_numeric($gd) ? (string) $gd : $days,
                'can_buy' => false,
            ]);
        }

        return $out;
    }

    private function token(string $base): string
    {
        return $this->cachedToken('label_studio_ups_token', function () use ($base) {
            $resp = $this->http(30)->withBasicAuth(trim((string) config('services.ups.client_id')), trim((string) config('services.ups.client_secret')))
                ->asForm()->post($base.'/security/v1/oauth/token', ['grant_type' => 'client_credentials']);
            if (! $resp->successful()) {
                throw self::failure($resp, 'UPS sign-in');
            }

            return [$resp->json('access_token'), (int) ($resp->json('expires_in') ?? 3600)];
        });
    }
}
