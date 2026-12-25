<?php

namespace App\Services\Shipping\Providers;

use App\Services\GofoExpressService;

/** GOFO Express cost estimation. Quote only (GOFO labels are created through the GOFO order flow). */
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

    public function quote(array $spec): array
    {
        $to = $spec['to'];
        $res = $this->api->costEstimation([
            'orderConsignee' => [
                'consigneeCountry' => $to['country'] ?: 'US',
                'consigneeState' => (string) $to['state'],
                'consigneeCity' => (string) $to['city'],
                'consigneeCode' => (string) $to['zip'],
                'consigneeStreet' => (string) $to['street1'],
            ],
            'weight' => round(self::lb($spec), 2),
            'weightUnit' => 'LB',
            'length' => (float) $spec['length'],
            'width' => (float) $spec['width'],
            'height' => (float) $spec['height'],
            'sizeUnit' => 'IN',
        ]);
        if ((int) ($res['code'] ?? 0) !== 200) {
            throw new \RuntimeException('GOFO: '.($res['msgEn'] ?? $res['msg'] ?? $res['error'] ?? 'cost estimate failed'));
        }
        $data = $res['data'] ?? null;
        $amount = null;
        $walk = static function ($value) use (&$walk, &$amount): void {
            if (! is_array($value) || $amount !== null) {
                return;
            }
            foreach (['totalFee', 'totalCost', 'totalAmount', 'estimateFee', 'freight', 'total', 'cost', 'fee', 'amount'] as $key) {
                if (isset($value[$key]) && is_numeric($value[$key])) {
                    $amount = round((float) $value[$key], 2);

                    return;
                }
            }
            foreach ($value as $child) {
                $walk($child);
            }
        };
        $walk($data);
        if ($amount === null) {
            throw new \RuntimeException('GOFO answered without a price.');
        }

        return [$this->rate('gofo', 'GOFO '.$this->api->productCode(), $amount, ['service_code' => $this->api->productCode(), 'can_buy' => false])];
    }
}
