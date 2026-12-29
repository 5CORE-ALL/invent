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
        $from = $spec['from'];
        $res = $this->api->costEstimation([
            'entryPort' => $this->api->entryPort($from),
            'orderConsignee' => [
                'consigneeCountry' => $to['country'] ?: 'US',
                'consigneeState' => (string) $to['state'],
                'consigneeCity' => (string) $to['city'],
                'consigneeCode' => (string) $to['zip'],
                'consigneeStreet' => (string) $to['street1'],
            ],
            // The price depends on the zone, so GOFO needs the origin as well.
            'orderShipper' => [
                'shipperCountry' => $from['country'] ?: 'US',
                'shipperState' => (string) $from['state'],
                'shipperCity' => (string) $from['city'],
                'shipperCode' => (string) $from['zip'],
                'shipperStreet' => (string) $from['street1'],
            ],
            'weight' => round(self::lb($spec), 2),
            'weightUnit' => 'LB',
            'length' => (float) $spec['length'],
            'width' => (float) $spec['width'],
            'height' => (float) $spec['height'],
            'sizeUnit' => 'IN',
        ]);
        if ((int) ($res['code'] ?? 0) !== 200) {
            throw new \RuntimeException(self::describeFailure($res, 'cost estimate failed'));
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

        return [$this->rate('gofo', 'GOFO '.$this->api->productCode(), $amount, [
            'service_code' => $this->api->productCode(),
            'can_buy' => $this->canBuy(),
            'ref' => ['productCode' => $this->api->productCode()],
        ])];
    }

    /** @param array<string, mixed> $res */
    private static function describeFailure(array $res, string $fallback): string
    {
        $msg = '';
        foreach (['msgEn', 'msg', 'error'] as $k) {
            if (trim((string) ($res[$k] ?? '')) !== '') {
                $msg = trim((string) $res[$k]);
                break;
            }
        }
        if ($msg === '') {
            $raw = trim((string) ($res['raw'] ?? ''));
            $msg = $raw !== '' ? mb_substr($raw, 0, 160) : $fallback;
        }

        return 'refused ('.$msg.') [code '.($res['code'] ?? '?').', HTTP '.($res['http_status'] ?? '?').']';
    }

    public function canBuy(): bool
    {
        return (bool) config('services.label_studio.gofo_label', true);
    }

    public function purchase(array $spec, array $rate): array
    {
        $to = $spec['to'];
        $from = $spec['from'];
        $res = $this->api->createOrder([
            'entryPort' => $this->api->entryPort($from),
            'productCode' => (string) ($rate['ref']['productCode'] ?? $this->api->productCode()),
            'customerOrderNo' => ($spec['order_number'] ?? '') !== '' ? (string) $spec['order_number'] : 'LS-'.now()->format('ymdHis'),
            'orderConsignee' => [
                'consigneeName' => (string) $to['name'], 'consigneePhone' => self::phone($spec, 'to'), 'consigneeEmail' => (string) $to['email'],
                'consigneeCountry' => $to['country'] ?: 'US', 'consigneeState' => (string) $to['state'], 'consigneeCity' => (string) $to['city'],
                'consigneeCode' => (string) $to['zip'], 'consigneeStreet' => trim($to['street1'].' '.$to['street2']),
            ],
            'orderShipper' => [
                'shipperName' => (string) ($from['name'] ?: $from['company']), 'shipperPhone' => self::phone($spec, 'from'),
                'shipperCountry' => $from['country'] ?: 'US', 'shipperState' => (string) $from['state'], 'shipperCity' => (string) $from['city'],
                'shipperCode' => (string) $from['zip'], 'shipperStreet' => trim($from['street1'].' '.$from['street2']),
            ],
            'weight' => round(self::lb($spec), 2), 'weightUnit' => 'LB',
            'length' => (float) $spec['length'], 'width' => (float) $spec['width'], 'height' => (float) $spec['height'], 'sizeUnit' => 'IN',
        ]);
        if ((int) ($res['code'] ?? 0) !== 200) {
            throw new \RuntimeException(self::describeFailure($res, 'order was refused'));
        }
        $orderNo = (string) (self::firstValue($res['data'] ?? [], ['orderNo', 'gofoOrderNo', 'trackingNo', 'trackingNumber']) ?? (is_scalar($res['data'] ?? null) ? $res['data'] : ''));
        if ($orderNo === '') {
            throw new \RuntimeException('GOFO accepted the order but returned no order number.');
        }
        $label = $this->api->getLabel($orderNo);
        $url = (string) (self::firstValue($label['data'] ?? [], ['labelUrl', 'url', 'pdfUrl', 'labelPdfUrl']) ?? (is_string($label['data'] ?? null) ? $label['data'] : ''));
        $tracking = (string) (self::firstValue($res['data'] ?? [], ['trackingNo', 'trackingNumber', 'waybillNo']) ?? $orderNo);

        return [
            'tracking' => $tracking,
            'label_url' => str_starts_with($url, 'http') ? $url : null,
            'label_base64' => null,
            'cost' => $rate['amount'] ?? null,
            'raw' => ['order_no' => $orderNo, 'create' => $res['data'] ?? null],
        ];
    }
}
