<?php

namespace App\Services\Shipping\Providers;

use App\Services\GofoExpressService;

/**
 * GOFO Express: prices a parcel (costEstimation) and buys the label (order create + label PDF).
 * The request bodies follow the GOFO Open API documentation; see GofoExpressService::buildPayload.
 * Parcels are tendered at the ORD entry port (GOFO_ENTRY_PORT overrides it).
 */
class GofoRateProvider extends RateProvider
{
    public function __construct(private GofoExpressService $api) {}

    public function key(): string
    {
        return 'gofo';
    }

    public function label(): string
    {
        return 'GOFO';
    }

    public function isConfigured(): bool
    {
        return $this->api->isConfigured();
    }

    public function canBuy(): bool
    {
        return (bool) config('services.label_studio.gofo_label', true);
    }

    public function quote(array $spec): array
    {
        $rates = [];
        foreach ($this->api->quoteLabel($spec) as $quote) {
            $rates[] = $this->rate('gofo', $quote['product_code'], $quote['amount'], [
                'currency' => $quote['currency'] !== '' ? $quote['currency'] : 'USD',
                'service_code' => $quote['product_code'],
                'can_buy' => $this->canBuy(),
                'ref' => ['productCode' => $quote['product_code'], 'entryPort' => $this->api->entryPort($spec['from'] ?? [])],
            ]);
        }

        return $rates;
    }

    public function purchase(array $spec, array $rate): array
    {
        $bought = $this->api->buyLabel($spec, (string) ($rate['ref']['productCode'] ?? ''));

        return [
            'tracking' => $bought['tracking'],
            'label_url' => null,
            'label_base64' => $bought['label_base64'],
            'label_ext' => $bought['label_ext'],
            'cost' => $rate['amount'] ?? null,
            'raw' => [
                'order_no' => $bought['order_no'],
                'customer_order_no' => $bought['customer_order_no'],
                'verification_pin' => $bought['verification_pin'],
                'product_code' => $bought['product_code'],
                'detail' => $bought['raw'],
            ],
        ];
    }
}
