<?php

namespace App\Services\Shipping\Providers;

/** FedEx Rates & Transit Times API (direct from FedEx). Needs the FedEx account number. Quote only. */
class FedexRateProvider extends RateProvider
{
    public function key(): string
    {
        return 'fedex';
    }

    public function label(): string
    {
        return 'FedEx API';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.fedex.client_id')) !== ''
            && trim((string) config('services.fedex.client_secret')) !== ''
            && trim((string) config('services.label_studio.fedex_account')) !== '';
    }

    public function quote(array $spec): array
    {
        $base = rtrim((string) config('services.fedex.api_base', 'https://apis.fedex.com'), '/');
        $from = $spec['from'];
        $to = $spec['to'];
        $body = [
            'accountNumber' => ['value' => trim((string) config('services.label_studio.fedex_account'))],
            'requestedShipment' => [
                'shipper' => ['address' => ['postalCode' => (string) $from['zip'], 'countryCode' => ($from['country'] ?: 'US'), 'stateOrProvinceCode' => self::stateCode((string) $from['state'])]],
                'recipient' => ['address' => array_filter([
                    'postalCode' => (string) $to['zip'], 'countryCode' => ($to['country'] ?: 'US'),
                    'stateOrProvinceCode' => self::stateCode((string) $to['state']), 'residential' => (bool) ($to['residential'] ?? true),
                ], static fn ($v) => $v !== '')],
                'pickupType' => 'USE_SCHEDULED_PICKUP',
                'rateRequestType' => ['ACCOUNT', 'LIST'],
                'requestedPackageLineItems' => [[
                    'weight' => ['units' => 'LB', 'value' => max(0.1, round(self::lb($spec), 2))],
                    'dimensions' => ['length' => (int) ceil((float) $spec['length']), 'width' => (int) ceil((float) $spec['width']), 'height' => (int) ceil((float) $spec['height']), 'units' => 'IN'],
                ]],
            ],
        ];
        $resp = $this->http(45)->withToken($this->token($base))->withHeaders(['X-locale' => 'en_US'])->asJson()->post($base.'/rate/v1/rates/quotes', $body);
        if (! $resp->successful()) {
            throw self::failure($resp, 'FedEx');
        }
        $out = [];
        foreach ((array) $resp->json('output.rateReplyDetails', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $details = array_values(array_filter((array) ($row['ratedShipmentDetails'] ?? []), 'is_array'));
            $chosen = null;
            foreach ($details as $d) {
                if (strtoupper((string) ($d['rateType'] ?? '')) === 'ACCOUNT') {
                    $chosen = $d;
                    break;
                }
            }
            $chosen ??= $details[0] ?? null;
            $amount = $chosen ? self::money($chosen['totalNetCharge'] ?? $chosen['totalNetFedExCharge'] ?? null) : null;
            if ($amount === null) {
                continue;
            }
            $date = (string) ($row['commit']['dateDetail']['dayFormat'] ?? '');
            $out[] = $this->rate('fedex', (string) ($row['serviceName'] ?? $row['serviceType'] ?? 'FedEx'), $amount, [
                'service_code' => (string) ($row['serviceType'] ?? ''),
                'days' => $date !== '' ? 'by '.substr($date, 0, 10) : null,
                'can_buy' => true,
                'ref' => ['serviceType' => (string) ($row['serviceType'] ?? '')],
            ]);
        }

        return $out;
    }

    public function canBuy(): bool
    {
        return true;
    }

    public function purchase(array $spec, array $rate): array
    {
        $service = (string) ($rate['ref']['serviceType'] ?? $rate['service_code'] ?? '');
        if ($service === '') {
            throw new \RuntimeException('FedEx rate is missing its service type.');
        }
        $base = rtrim((string) config('services.fedex.api_base', 'https://apis.fedex.com'), '/');
        $from = $spec['from'];
        $to = $spec['to'];
        $party = function (array $a, string $side) use ($spec) {
            return [
                'contact' => array_filter([
                    'personName' => ($a['name'] ?? '') ?: (($a['company'] ?? '') ?: 'Shipping'),
                    'companyName' => (string) ($a['company'] ?? ''),
                    'phoneNumber' => self::phone($spec, $side),
                ], static fn ($v) => $v !== ''),
                'address' => array_filter([
                    'streetLines' => array_values(array_filter([(string) ($a['street1'] ?? ''), (string) ($a['street2'] ?? '')])),
                    'city' => (string) ($a['city'] ?? ''),
                    'stateOrProvinceCode' => self::stateCode((string) ($a['state'] ?? '')),
                    'postalCode' => (string) ($a['zip'] ?? ''),
                    'countryCode' => ($a['country'] ?? '') ?: 'US',
                    'residential' => $side === 'to' ? (bool) ($a['residential'] ?? true) : false,
                ], static fn ($v) => $v !== '' && $v !== []),
            ];
        };
        $account = trim((string) config('services.label_studio.fedex_account'));
        $body = [
            'labelResponseOptions' => 'LABEL',
            'accountNumber' => ['value' => $account],
            'requestedShipment' => [
                'shipDatestamp' => now()->toDateString(),
                'pickupType' => 'USE_SCHEDULED_PICKUP',
                'serviceType' => $service,
                'packagingType' => 'YOUR_PACKAGING',
                'shippingChargesPayment' => ['paymentType' => 'SENDER'],
                'shipper' => $party($from, 'from'),
                'recipients' => [$party($to, 'to')],
                'labelSpecification' => ['labelFormatType' => 'COMMON2D', 'imageType' => 'PDF', 'labelStockType' => 'PAPER_4X6'],
                'requestedPackageLineItems' => [[
                    'weight' => ['units' => 'LB', 'value' => max(0.1, round(self::lb($spec), 2))],
                    'dimensions' => ['length' => (int) ceil((float) $spec['length']), 'width' => (int) ceil((float) $spec['width']), 'height' => (int) ceil((float) $spec['height']), 'units' => 'IN'],
                ]],
            ],
        ];
        $resp = $this->http(60)->withToken($this->token($base))->withHeaders(['X-locale' => 'en_US'])->asJson()->post($base.'/ship/v1/shipments', $body);
        if (! $resp->successful()) {
            throw self::failure($resp, 'FedEx label');
        }
        $shipment = (array) $resp->json('output.transactionShipments.0', []);
        $tracking = (string) ($shipment['masterTrackingNumber'] ?? self::firstValue($shipment, ['trackingNumber']) ?? '');
        $label = (string) (self::firstValue($shipment['pieceResponses'] ?? [], ['encodedLabel']) ?? '');
        $labelUrl = (string) (self::firstValue($shipment['pieceResponses'] ?? [], ['url']) ?? '');
        if ($tracking === '' || ($label === '' && $labelUrl === '')) {
            throw new \RuntimeException('FedEx answered but the label or tracking number was missing.');
        }
        $net = self::firstValue($shipment['completedShipmentDetail']['shipmentRating'] ?? [], ['totalNetCharge', 'totalNetFedExCharge']);

        return [
            'tracking' => $tracking,
            'label_url' => $label === '' ? $labelUrl : null,
            'label_base64' => $label !== '' ? $label : null,
            'label_ext' => 'pdf',
            'cost' => self::money($net) ?? ($rate['amount'] ?? null),
            'raw' => ['tracking' => $tracking, 'service' => $service, 'net' => $net],
        ];
    }

    private function token(string $base): string
    {
        return $this->cachedToken('label_studio_fedex_token_'.md5($base), function () use ($base) {
            $resp = $this->http(30)->asForm()->post($base.'/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => trim((string) config('services.fedex.client_id')),
                'client_secret' => trim((string) config('services.fedex.client_secret')),
            ]);
            if (! $resp->successful()) {
                throw self::failure($resp, 'FedEx sign-in');
            }

            return [$resp->json('access_token'), (int) ($resp->json('expires_in') ?? 3600)];
        });
    }
}
