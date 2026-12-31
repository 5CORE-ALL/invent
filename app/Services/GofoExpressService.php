<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GOFO Express Open API client (Basic Auth).
 *
 * Base: https://dmsapi.gofoexpress.com
 * Docs paths: /open-api/v2/order/*
 */
class GofoExpressService
{
    protected string $baseUrl;

    protected string $username;

    protected string $password;

    protected string $productCode;

    protected int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.gofo.api_base', 'https://dmsapi.gofoexpress.com'), '/');
        $this->username = (string) config('services.gofo.username', '');
        $this->password = (string) config('services.gofo.password', '');
        $this->productCode = (string) config('services.gofo.product_code', 'GOFO Parcel Pickup');
        $this->timeout = max(5, (int) config('services.gofo.http_timeout', 30));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->username !== '' && $this->password !== '';
    }

    public function setTimeout(int $seconds): void
    {
        $this->timeout = max(3, $seconds);
    }

    public function productCode(): string
    {
        return $this->productCode;
    }

    /** Entry ports (hubs) GOFO accepts parcels at, from the GOFO Open API documentation. */
    public const ENTRY_PORTS = ['EWR', 'PHX', 'IAH', 'DFW', 'SEA', 'SFO', 'LAX', 'ORD', 'JFK', 'ATL', 'MCO', 'MIA'];

    /** Entry port used when none is configured: our parcels are tendered at Chicago. */
    public const DEFAULT_ENTRY_PORT = 'ORD';

    /**
     * GOFO refuses estimates and orders without an entry port. It is ORD (Chicago) unless GOFO_ENTRY_PORT in .env
     * names another port from ENTRY_PORTS.
     *
     * @param  array<string, mixed>  $from  unused, kept so existing callers keep working
     */
    public function entryPort(array $from = []): string
    {
        $set = strtoupper(trim((string) config('services.gofo.entry_port', self::DEFAULT_ENTRY_PORT)));

        return in_array($set, self::ENTRY_PORTS, true) ? $set : self::DEFAULT_ENTRY_PORT;
    }

    /** Product codes quoted / bought, in the order tried: small parcels first, then large-parcel ground pickup. */
    public function productCodes(): array
    {
        $codes = array_values(array_filter(array_map('trim', explode(',', (string) config('services.gofo.product_codes', '')))));

        return $codes !== [] ? $codes : [$this->productCode];
    }

    private const STATE_NAMES = [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado',
        'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia',
        'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
        'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts',
        'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana',
        'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico',
        'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
        'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota',
        'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington',
        'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming', 'PR' => 'Puerto Rico',
    ];

    private static function stateName(string $state): string
    {
        $state = trim($state);

        return self::STATE_NAMES[strtoupper($state)] ?? $state;
    }

    private static function zip5(string $zip): string
    {
        return substr(preg_replace('/\D/', '', $zip) ?? '', 0, 5);
    }

    private static function clip(string $value, int $max): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);

        return mb_substr($value, 0, $max);
    }

    /** First usable phone (10-14 digits, a leading US "1" dropped); '' when none. */
    private static function phoneDigits(string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            $digits = preg_replace('/\D/', '', $candidate) ?? '';
            if (strlen($digits) === 11 && $digits[0] === '1') {
                $digits = substr($digits, 1);
            }
            if (strlen($digits) >= 10 && strlen($digits) <= 14) {
                return $digits;
            }
        }

        return '';
    }

    /**
     * The body of costEstimation / create, in the shape the GOFO Open API documents: the weight in kg and the sizes in
     * cm inside orderGoods, a declared value in USD (0.0001 - 100), an item list, the entry port and a 5 digit ZIP.
     *
     * @param  array<string, mixed>  $spec  Label Studio shipment spec (from, to, weight_oz, length, width, height in inches, value, order_number)
     * @return array<string, mixed>
     *
     * @throws \RuntimeException when the address or the parcel cannot be sent to GOFO
     */
    public function buildPayload(array $spec, string $productCode, bool $forOrder = false): array
    {
        $from = (array) ($spec['from'] ?? []);
        $to = (array) ($spec['to'] ?? []);
        $str = static fn (array $a, string $k): string => trim((string) ($a[$k] ?? ''));

        $lb = max(0.01, ((float) ($spec['weight_oz'] ?? 0)) / 16);
        $kg = min(99.0, max(0.001, round($lb * 0.45359237, 3)));
        $cm = static fn ($inches): float => min(999.0, max(1.0, round(((float) $inches) * 2.54, 2)));
        $declared = (float) ($spec['value'] ?? 0);
        if ($declared <= 0) {
            $declared = (float) config('services.gofo.declared_value', 20);
        }
        $declared = round(min(100.0, max(0.01, $declared)), 2);

        // GOFO waybills show this ship-from block ("Gofo, 2217 S Edwin C Moses Blvd, Dayton OH"). Set GOFO_FROM_OVERRIDE=false
        // in .env to send the order's own warehouse instead.
        $fixed = (array) config('services.gofo.from', []);
        if (! empty($fixed['enabled']) && trim((string) ($fixed['street1'] ?? '')) !== '') {
            $from = array_merge($from, array_filter([
                'name' => $fixed['name'] ?? '',
                'company' => $fixed['name'] ?? '',
                'street1' => $fixed['street1'] ?? '',
                'street2' => '',
                'city' => $fixed['city'] ?? '',
                'state' => $fixed['state'] ?? '',
                'zip' => $fixed['zip'] ?? '',
                'phone' => $fixed['phone'] ?? '',
            ], static fn ($v, $k) => $k === 'street2' || trim((string) $v) !== '', ARRAY_FILTER_USE_BOTH));
        }

        $shipperPhone = self::phoneDigits($str($from, 'phone'));
        $consigneePhone = self::phoneDigits($str($to, 'phone'), $str($from, 'phone'));
        if ($shipperPhone === '' || $consigneePhone === '') {
            throw new \RuntimeException('GOFO needs a 10 digit phone for the shipper and the consignee (set SHIP_FROM_PHONE in .env).');
        }
        $toZip = self::zip5($str($to, 'zip'));
        $fromZip = self::zip5($str($from, 'zip'));
        if (strlen($toZip) !== 5 || strlen($fromZip) !== 5) {
            throw new \RuntimeException('GOFO needs a 5 digit ZIP for both the ship-from and the ship-to address.');
        }
        $street1 = $str($to, 'street1');
        if ($street1 === '') {
            throw new \RuntimeException('GOFO needs the street address of the consignee.');
        }

        $consignee = [
            'consigneeName' => self::clip($str($to, 'name') !== '' ? $str($to, 'name') : 'Customer', 100),
            'consigneePhone' => $consigneePhone,
            'consigneeCountry' => 'US',
            'consigneeState' => self::clip(self::stateName($str($to, 'state')), 35),
            'consigneeCity' => self::clip($str($to, 'city'), 50),
            'consigneeStreet' => self::clip(trim($street1.' '.$str($to, 'street2')), 130),
            'address1' => self::clip($street1, 130),
            'consigneeCode' => $toZip,
        ];
        if ($str($to, 'street2') !== '') {
            $consignee['address2'] = self::clip($str($to, 'street2'), 130);
        }
        if ($str($to, 'email') !== '') {
            $consignee['consigneeEmail'] = self::clip($str($to, 'email'), 100);
        }
        $shipper = [
            'shipperName' => self::clip($str($from, 'name') !== '' ? $str($from, 'name') : ($str($from, 'company') !== '' ? $str($from, 'company') : 'Warehouse'), 50),
            'shipperPhone' => $shipperPhone,
            'shipperCountry' => 'US',
            'shipperState' => self::clip(self::stateName($str($from, 'state')), 35),
            'shipperCity' => self::clip($str($from, 'city'), 50),
            'shipperStreet' => self::clip(trim($str($from, 'street1').' '.$str($from, 'street2')), 100),
            'shipperCode' => $fromZip,
        ];

        $payload = [
            'productCode' => $productCode,
            'entryPort' => $this->entryPort($from),
            'declaredValue' => $declared,
            'orderGoods' => [
                'weight' => $kg,
                'length' => $cm($spec['length'] ?? 0),
                'width' => $cm($spec['width'] ?? 0),
                'height' => $cm($spec['height'] ?? 0),
            ],
            'orderShipper' => $shipper,
            'orderConsignee' => $consignee,
            'orderItemList' => [[
                'itemNameEn' => self::clip((string) (($spec['item_name'] ?? '') !== '' ? $spec['item_name'] : config('services.gofo.item_name', 'General merchandise')), 128),
                'itemQty' => 1,
            ]],
        ];
        if ($forOrder) {
            $ref = trim((string) ($spec['order_number'] ?? ''));
            $ref = $ref !== '' ? $ref : 'LS-'.now()->format('ymdHis');
            $payload['cOrderNo'] = self::clip(preg_replace('/[^A-Za-z0-9._\-]/', '', $ref) ?: 'LS-'.now()->format('ymdHis'), 30);
            // The text GOFO prints at the bottom of the waybill (ytReference, "display content for the waybill reference field"):
            //   SKU * qty
            //   ----------------
            //   Order No:374899
            $orderNo = ltrim($ref, '# ');
            $lines = array_values(array_filter(array_map('trim', (array) ($spec['sku_lines'] ?? []))));
            if ($lines === [] && trim((string) ($spec['skus'] ?? '')) !== '') {
                $lines = [trim((string) $spec['skus'])];
            }
            if ($lines !== []) {
                $payload['ytReference'] = implode("\n", $lines)."\n".str_repeat('-', 16)."\nOrder No:".$orderNo;
                $payload['_short_reference'] = ['ytReference' => self::clip($lines[0], 30), 'referenceNo' => self::clip($orderNo, 30)];
            } else {
                $payload['ytReference'] = 'Order No:'.$orderNo;
            }
        }

        return $payload;
    }

    /** "refused (reason) [code N, HTTP N]" from a failed GOFO answer. */
    public static function describeFailure(array $res, string $fallback): string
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

    /** The first value found under one of these keys, anywhere in a decoded answer (key match ignores case). */
    private static function pick(mixed $data, array $keys): mixed
    {
        if (! is_array($data)) {
            return null;
        }
        $wanted = array_map('strtolower', $keys);
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $wanted, true) && $v !== null && $v !== '' && ! is_array($v)) {
                return $v;
            }
        }
        foreach ($data as $v) {
            $hit = self::pick($v, $keys);
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * What each GOFO product charges for this parcel (costEstimation). One entry per product GOFO priced.
     *
     * @param  array<string, mixed>  $spec
     * @param  list<string>|null  $productCodes  default: productCodes()
     * @return list<array{product_code: string, amount: float, currency: string, raw: mixed}>
     *
     * @throws \RuntimeException when GOFO priced none of the products (the reason is in the message)
     */
    public function quoteLabel(array $spec, ?array $productCodes = null): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('GOFO credentials are not configured (GOFO_USERNAME / GOFO_PASSWORD).');
        }
        $out = [];
        $errors = [];
        foreach ($productCodes ?? $this->productCodes() as $code) {
            $res = $this->costEstimation($this->buildPayload($spec, $code, false));
            if (! empty($res['ok'])) {
                $amount = self::pick($res['data'] ?? null, ['totalTaxAmount', 'totalAmount', 'totalFee', 'totalCost', 'estimateFee', 'freight', 'total', 'cost', 'fee', 'amount']);
                if (is_numeric($amount) && (float) $amount > 0) {
                    $out[] = [
                        'product_code' => $code,
                        'amount' => round((float) $amount, 2),
                        'currency' => strtoupper((string) (self::pick($res['data'] ?? null, ['currencyName', 'currency']) ?? 'USD')),
                        'raw' => $res['data'] ?? null,
                    ];

                    continue;
                }
                $errors[] = $code.': answered without a price';

                continue;
            }
            $errors[] = $code.': '.self::describeFailure($res, 'cost estimate failed');
            // The service itself is down or refuses our login: asking for the next product would fail the same way.
            if (in_array((int) ($res['code'] ?? 0), [401, 500], true)) {
                break;
            }
        }
        if ($out === []) {
            throw new \RuntimeException(implode('; ', $errors) ?: 'GOFO did not return a price.');
        }

        return $out;
    }

    /**
     * Create the GOFO order (this buys the label) and download the label PDF.
     *
     * @param  array<string, mixed>  $spec
     * @return array{tracking: string, order_no: string, customer_order_no: string, verification_pin: ?string, label_base64: ?string, label_ext: string, product_code: string, raw: mixed}
     *
     * @throws \RuntimeException when GOFO refuses the order
     */
    public function buyLabel(array $spec, ?string $productCode = null): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('GOFO credentials are not configured (GOFO_USERNAME / GOFO_PASSWORD).');
        }
        $productCode = trim((string) $productCode) !== '' ? trim((string) $productCode) : $this->productCode;
        $payload = $this->buildPayload($spec, $productCode, true);
        $short = $payload['_short_reference'] ?? null;
        unset($payload['_short_reference']);
        $res = $this->createOrder($payload);
        // If GOFO refuses the long reference text (its document says 30 characters), send a short one instead.
        if (empty($res['ok']) && is_array($short)
            && preg_match('/ytreference|reference|length|too long|size/i', (string) ($res['msgEn'] ?? '').' '.(string) ($res['msg'] ?? '').' '.(string) ($res['raw'] ?? '')) === 1) {
            $res = $this->createOrder(array_merge($payload, $short));
        }
        if (empty($res['ok'])) {
            throw new \RuntimeException(self::describeFailure($res, 'order was refused'));
        }
        $data = $res['data'] ?? null;
        $waybill = (string) (self::pick($data, ['waybillNo', 'thirdWaybillNo', 'trackingNo', 'trackingNumber', 'orderNo']) ?? '');
        $customerNo = (string) (self::pick($data, ['cOrderNo', 'customerOrderNo']) ?? $payload['cOrderNo']);
        $orderNo = $waybill !== '' ? $waybill : $customerNo;
        if ($orderNo === '') {
            throw new \RuntimeException('GOFO accepted the order but returned no waybill number.');
        }
        $label = $this->fetchLabel($orderNo, $customerNo);

        return [
            'tracking' => $waybill !== '' ? $waybill : $orderNo,
            'order_no' => $orderNo,
            'customer_order_no' => $customerNo,
            'verification_pin' => ($pin = self::pick($data, ['verificationPin'])) !== null ? (string) $pin : null,
            'label_base64' => $label['base64'],
            'label_ext' => 'pdf',
            'product_code' => $productCode,
            'raw' => ['create' => $data, 'label' => $label['error'] ?? null],
        ];
    }

    /**
     * The label PDF of an order, base64 encoded (getOrderLabelUrlV2 -> data.base64code). GOFO makes the file a moment
     * after the order, so it is asked again a few times.
     *
     * @return array{base64: ?string, error: ?string}
     */
    public function fetchLabel(string $orderNo, string $alternateNo = ''): array
    {
        $error = null;
        foreach ([0, 1, 2] as $attempt) {
            if ($attempt > 0) {
                usleep(1_200_000);
            }
            foreach (array_values(array_unique(array_filter([$orderNo, $alternateNo]))) as $no) {
                $res = $this->getLabel($no);
                if (! empty($res['ok'])) {
                    $b64 = self::pick($res['data'] ?? null, ['base64code', 'base64', 'labelBase64']);
                    if (! is_string($b64) && is_string($res['data'] ?? null)) {
                        $b64 = $res['data'];
                    }
                    if (is_string($b64) && strlen($b64) > 100) {
                        return ['base64' => $b64, 'error' => null];
                    }
                }
                $error = self::describeFailure($res, 'no label file yet');
            }
        }

        return ['base64' => null, 'error' => $error];
    }

    /**
     * Lightweight connectivity check (auth + delivery zip probe).
     *
     * @return array{ok:bool,code:?int,msg:?string,data:mixed}
     */
    public function ping(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'code' => null, 'msg' => 'GOFO credentials not configured', 'data' => null];
        }

        $res = $this->verifyDelivery([
            'consigneeCountry' => 'US',
            'consigneeState' => 'California',
            'consigneeCity' => 'Los Angeles',
            'consigneeCode' => '90210',
        ]);

        $code = $res['code'] ?? null;

        return [
            'ok' => $code === 200,
            'code' => is_numeric($code) ? (int) $code : null,
            'msg' => (string) ($res['msgEn'] ?? $res['msg'] ?? $res['error'] ?? ''),
            'data' => $res['data'] ?? null,
        ];
    }

    /**
     * @param  array{consigneeCountry:string,consigneeCode:string,consigneeState?:string,consigneeCity?:string,consigneeArea?:string,consigneeStreet?:string}  $consignee
     * @return array<string, mixed>
     */
    public function verifyDelivery(array $consignee): array
    {
        return $this->request('POST', '/open-api/v2/order/verifyDelivery', [
            'orderConsignee' => $consignee,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function track(string $orderNo): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') {
            return ['ok' => false, 'code' => 301, 'msg' => 'orderNo required', 'msgEn' => 'orderNo required', 'data' => null];
        }

        return $this->request('GET', '/open-api/v2/order/track/'.rawurlencode($orderNo));
    }

    /**
     * @return array<string, mixed>
     */
    public function getLabel(string $orderNo): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') {
            return ['ok' => false, 'code' => 301, 'msg' => 'orderNo required', 'msgEn' => 'orderNo required', 'data' => null];
        }

        return $this->request('GET', '/open-api/v2/order/getOrderLabelUrlV2', [
            'orderNo' => $orderNo,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createOrder(array $payload): array
    {
        if (empty($payload['productCode'])) {
            $payload['productCode'] = $this->productCode;
        }

        // GOFO refuses orders without a pickup type (code 301, e.g. "order.pickupType.type.exception" = the value has the
        // wrong type). Its allowed values are not in the documents we have, so GOFO_PICKUP_FIELD / GOFO_PICKUP_METHOD in
        // .env set it for good; otherwise likely values are tried and the one GOFO accepts is remembered. A refused
        // (validation) order costs nothing.
        $known = Cache::get(self::PICKUP_CACHE);
        $configuredField = trim((string) config('services.gofo.pickup_field', ''));
        $configuredValue = config('services.gofo.pickup_method');
        $configured = $configuredField !== '' && $configuredValue !== null && $configuredValue !== '';
        if ($configured) {
            $payload[$configuredField] = is_numeric($configuredValue) ? $configuredValue + 0 : $configuredValue;
        } elseif (is_array($known)) {
            $payload = $this->withPickup($payload, $known['value'], (array) ($known['fields'] ?? self::PICKUP_FIELDS));
        }

        $res = $this->request('POST', '/open-api/v2/order/create', $payload);
        if (! empty($res['ok']) || ! self::isPickupMethodError($res) || $configured) {
            return $res;
        }

        // The error names the field ("order.pickupType.type.exception"): send only that one.
        $fields = self::pickupFieldsFrom($res) ?: self::PICKUP_FIELDS;
        foreach (self::PICKUP_FIELDS as $f) {
            unset($payload[$f]);
        }
        $tried = [];
        foreach (self::PICKUP_VALUES as $value) {
            $try = $this->request('POST', '/open-api/v2/order/create', $this->withPickup($payload, $value, $fields));
            $tried[] = is_scalar($value) ? (string) $value : json_encode($value);
            if (! empty($try['ok'])) {
                Cache::forever(self::PICKUP_CACHE, ['value' => $value, 'fields' => $fields]);
                Log::info('GOFO accepted the pickup method', ['value' => $value, 'fields' => $fields]);

                return $try;
            }
            if (! self::isPickupMethodError($try)) {
                // A different complaint now: the pickup value was accepted but something else is wrong.
                Cache::forever(self::PICKUP_CACHE, ['value' => $value, 'fields' => $fields]);

                return $try;
            }
        }
        $res['msgEn'] = trim((string) ($res['msgEn'] ?? $res['msg'] ?? 'Product pickup method cannot be empty'))
            .'. Tried '.implode(', ', $tried).' under '.implode(', ', $fields).'. Ask GOFO which value "'.implode('/', $fields).'" takes, then set GOFO_PICKUP_FIELD and GOFO_PICKUP_METHOD in .env.';

        return $res;
    }

    private const PICKUP_CACHE = 'gofo_pickup_method_v2';

    /** Likely JSON names of the pickup field. */
    private const PICKUP_FIELDS = ['pickupType', 'pickupMethod', 'productPickupMethod', 'pickUpMethod', 'pickUpType'];

    /** Likely values (numbers first: a string where GOFO wants a number is the "type" error). */
    private const PICKUP_VALUES = [1, 2, 0, '1', '2', 'PICKUP', 'Pickup', 'DOOR_PICKUP'];

    /** @param  list<string>  $fields */
    private function withPickup(array $payload, mixed $value, array $fields = self::PICKUP_FIELDS): array
    {
        foreach ($fields as $field) {
            $payload[$field] = $value;
        }

        return $payload;
    }

    /** @param  array<string, mixed>  $res */
    private static function isPickupMethodError(array $res): bool
    {
        $text = strtolower((string) ($res['msgEn'] ?? '').' '.(string) ($res['msg'] ?? '').' '.(string) ($res['raw'] ?? ''));

        return str_contains($text, 'pickup method') || str_contains($text, 'pick-up method') || str_contains($text, 'pick up method')
            || str_contains($text, 'pickuptype') || str_contains($text, 'pickup_type');
    }

    /**
     * The field GOFO complains about, from "order.pickupType.type.exception".
     *
     * @param  array<string, mixed>  $res
     * @return list<string>
     */
    private static function pickupFieldsFrom(array $res): array
    {
        $text = (string) ($res['msgEn'] ?? '').' '.(string) ($res['msg'] ?? '').' '.(string) ($res['raw'] ?? '');

        return preg_match('/order\.([A-Za-z]*[Pp]ick[A-Za-z]*)\./', $text, $m) === 1 ? [$m[1]] : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function costEstimation(array $payload): array
    {
        if (empty($payload['productCode'])) {
            $payload['productCode'] = $this->productCode;
        }

        return $this->request('POST', '/open-api/v2/order/costEstimation', $payload);
    }

    /**
     * Raw call to any GOFO path (used by the gofo:probe diagnostic).
     *
     * @param  array<string, mixed>|null  $queryOrBody
     * @return array<string, mixed>
     */
    public function call(string $method, string $path, ?array $queryOrBody = null): array
    {
        return $this->request($method, $path, $queryOrBody);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelOrder(string $orderNo, string $remarks = ''): array
    {
        $body = ['orderNo' => trim($orderNo)];
        if (trim($remarks) !== '') {
            $body['remarks'] = trim($remarks);
        }

        return $this->request('POST', '/open-api/v2/order/cancel', $body);
    }

    /**
     * Look up a 4Seller/GOFO label by marketplace or customer order number.
     * 4Seller buys GOFO labels using the platform order id as GOFO's orderNo.
     *
     * @param  list<string>  $refs
     * @return array{tracking: string, carrier: string, source: string, gofo_order_no: string}|null
     */
    public function findShipment(array $refs, bool $fast = false): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        // 4Seller buys the label. GOFO's orderNo is the GFUS waybill it returns,
        // not the Amazon/Shopify id. Track-by-marketplace-id is always "No data"
        // (code 305), including for orders that already have a GFUS number.
        $candidates = array_values(array_filter(
            self::orderNoCandidates($refs, $fast ? 4 : 8),
            static fn (string $orderNo): bool => self::isGofoOrderNo($orderNo)
        ));

        foreach ($candidates as $orderNo) {
            $fromTrack = null;
            $res = $this->track($orderNo);
            if (! empty($res['ok'])) {
                $fromTrack = self::extractTracking($res['data'] ?? null);
            }

            $fromLabel = null;
            $trackHasNumber = $fromTrack !== null && strlen((string) ($fromTrack['tracking'] ?? '')) >= 8;
            if (! $fast || ! $trackHasNumber) {
                $label = $this->getLabel($orderNo);
                if (! empty($label['ok'])) {
                    $fromLabel = self::extractTracking($label['data'] ?? null);
                }
            }

            $tracking = $fromLabel['tracking'] ?? $fromTrack['tracking'] ?? null;
            if ($tracking === null || strlen($tracking) < 8) {
                continue;
            }
            if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $tracking)) {
                continue;
            }

            $carrier = (string) ($fromLabel['carrier'] ?? $fromTrack['carrier'] ?? 'GOFO');
            if ($carrier === '') {
                $carrier = 'GOFO';
            }

            return [
                'tracking' => $tracking,
                'carrier' => $carrier,
                'source' => 'gofo',
                'gofo_order_no' => $orderNo,
            ];
        }

        return null;
    }

    /**
     * True when the value is a GOFO waybill (GFUS…) or a 4Seller GOFO order number (S…).
     * Marketplace ids such as 114-3841207-4168263 and Amz114-… are not GOFO order numbers.
     */
    public static function isGofoOrderNo(string $value): bool
    {
        $v = strtoupper(ltrim(trim($value), '#'));

        return preg_match('/^GF[A-Z]{2,4}\d{8,}$/', $v) === 1
            || preg_match('/^S\d{10,}$/', $v) === 1;
    }

    /**
     * 4Seller often stores the platform id as GOFO orderNo, or as TT-/tiktok- prefixed.
     *
     * @param  list<string>  $refs
     * @return list<string>
     */
    public static function orderNoCandidates(array $refs, int $max = 8): array
    {
        $amzFirst = [];
        $rest = [];
        foreach ($refs as $ref) {
            foreach (self::orderNoVariants((string) $ref) as $candidate) {
                $plain = strtolower(ltrim($candidate, '#'));
                if (strlen($candidate) < 6) {
                    continue;
                }
                // Shopify #334262 (5–10 digits) is not a GOFO orderNo we should guess.
                if (preg_match('/^\d{5,10}$/', $plain)) {
                    continue;
                }
                // 4Seller buys Amazon labels with Amz111-… as GOFO orderNo — try those first.
                $bucket = preg_match('/^#?amz\d{3}-\d{7}-\d{7}$/i', $candidate) === 1
                    ? 'amzFirst'
                    : 'rest';
                if ($bucket === 'amzFirst') {
                    if (! in_array($candidate, $amzFirst, true)) {
                        $amzFirst[] = $candidate;
                    }
                } elseif (! in_array($candidate, $rest, true) && ! in_array($candidate, $amzFirst, true)) {
                    $rest[] = $candidate;
                }
            }
        }

        return array_slice(array_merge($amzFirst, $rest), 0, max(1, $max));
    }

    /**
     * @return list<string>
     */
    public static function orderNoVariants(string $ref): array
    {
        $ref = trim($ref);
        if ($ref === '') {
            return [];
        }
        $variants = [$ref];
        $plain = ltrim($ref, '#');
        if ($plain !== $ref) {
            $variants[] = $plain;
        }
        if (preg_match('/^(?:TT2?|tiktok2?)-(.+)$/i', $plain, $m)) {
            $tail = trim((string) ($m[1] ?? ''));
            if ($tail !== '') {
                $variants[] = $tail;
            }
        }
        if (preg_match('/^PO-(.+)$/i', $plain, $m)) {
            $tail = trim((string) ($m[1] ?? ''));
            if ($tail !== '') {
                $variants[] = $tail;
            }
        }
        if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $plain) === 1) {
            $variants[] = str_replace('-', '', $plain);
            $variants[] = 'Amz'.$plain;
            $variants[] = '#Amz'.$plain;
        }

        return $variants;
    }

    /**
     * @return array{tracking: string, carrier: string}|null
     */
    protected function trackingFromPayload(mixed $data): ?array
    {
        return self::extractTracking($data);
    }

    /**
     * @return array{tracking: string, carrier: string}|null
     */
    public static function extractTracking(mixed $data): ?array
    {
        if (! is_array($data)) {
            return null;
        }

        $tracking = null;
        $carrier = '';
        $walk = static function ($value, $key = '') use (&$walk, &$tracking, &$carrier): void {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    $walk($v, (string) $k);
                }

                return;
            }
            $k = strtolower((string) $key);
            $s = trim((string) $value);
            if ($s === '') {
                return;
            }
            if ($carrier === '' && preg_match('/carrier|last.?mile.?carrier|logistics.?company/', $k) && ! is_numeric($s)) {
                $carrier = $s;
            }
            $tn = strtoupper(preg_replace('/\s+/', '', $s) ?? '');
            if ($tracking !== null || strlen($tn) < 8) {
                return;
            }
            if (preg_match('/^GF[A-Z]{2,4}\d{8,}$/', $tn)) {
                $tracking = $tn;

                return;
            }
            if (! preg_match('/(last.?mile|tracking|waybill|mail.?no|hawb|server.?hawb|shipper.?hawb|logistics.?no|label.?no|track.?no|frt.?track)/', $k)) {
                return;
            }
            if (preg_match('/url|link|status|time|date|context|move/', $k) && ! preg_match('/track|hawb|waybill/', $k)) {
                return;
            }
            $tracking = $tn;
        };
        $walk($data);

        if ($tracking === null) {
            return null;
        }

        return [
            'tracking' => $tracking,
            'carrier' => $carrier !== '' ? $carrier : 'GOFO',
        ];
    }

    /**
     * Map GOFO trajectory codes / English text to normalized shipment statuses.
     */
    public function normalizeTrackStatus(string $operationMove, string $enContext = ''): string
    {
        $code = trim($operationMove);
        $hay = strtolower(trim($enContext));

        if ($hay !== '' && str_contains($hay, 'delivered') && ! str_contains($hay, 'not delivered')) {
            return ShipmentTrackingService::STATUS_DELIVERED;
        }
        if (str_contains($hay, 'out for delivery')) {
            return ShipmentTrackingService::STATUS_OUT_FOR_DELIV;
        }
        // Label exists and the carrier has not taken the package yet.
        if (str_contains($hay, 'label created')
            || str_contains($hay, 'shipment information')
            || str_contains($hay, 'awaiting')
            || str_contains($hay, 'not received the package')
            || str_contains($hay, 'has not received')
        ) {
            return ShipmentTrackingService::STATUS_INFO_RECEIVED;
        }

        return match ($code) {
            '205', '257' => ShipmentTrackingService::STATUS_DELIVERED,
            '208' => ShipmentTrackingService::STATUS_OUT_FOR_DELIV,
            '206', '300', '301' => ShipmentTrackingService::STATUS_EXCEPTION,
            '100' => ShipmentTrackingService::STATUS_INFO_RECEIVED,
            '200', '201', '202', '203' => ShipmentTrackingService::STATUS_IN_TRANSIT,
            default => (str_contains($hay, 'delivered')
                ? ShipmentTrackingService::STATUS_DELIVERED
                : (str_contains($hay, 'out for delivery')
                    ? ShipmentTrackingService::STATUS_OUT_FOR_DELIV
                    : (str_contains($hay, 'fail') || str_contains($hay, 'exception') || str_contains($hay, 'lost')
                        ? ShipmentTrackingService::STATUS_EXCEPTION
                        : ($hay !== '' || $code !== ''
                            ? ShipmentTrackingService::STATUS_IN_TRANSIT
                            : ShipmentTrackingService::STATUS_NOT_FOUND)))),
        };
    }

    /**
     * @param  array<string, mixed>|null  $queryOrBody
     * @return array<string, mixed>
     */
    protected function request(string $method, string $path, ?array $queryOrBody = null): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'code' => 401,
                'msg' => 'GOFO credentials not configured',
                'msgEn' => 'GOFO credentials not configured',
                'data' => null,
                'error' => 'not_configured',
            ];
        }

        $url = $this->baseUrl.'/'.ltrim($path, '/');
        $method = strtoupper($method);

        try {
            $pending = Http::timeout($this->timeout)
                ->connectTimeout(min(5, $this->timeout))
                ->withOptions([
                    'curl' => [
                        // A stalled GOFO socket otherwise sits in poll() for hours; Http::timeout does not abort it.
                        CURLOPT_LOW_SPEED_LIMIT => 100,
                        CURLOPT_LOW_SPEED_TIME => min(20, max(8, $this->timeout)),
                    ],
                ])
                ->withoutVerifying()
                ->acceptJson()
                ->withBasicAuth($this->username, $this->password);

            $response = match ($method) {
                'GET' => $pending->get($url, $queryOrBody ?? []),
                'POST' => $pending->asJson()->post($url, $queryOrBody ?? []),
                default => $pending->send($method, $url, ['json' => $queryOrBody ?? []]),
            };
        } catch (\Throwable $e) {
            Log::warning('GOFO API request failed', [
                'method' => $method,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'code' => 500,
                'msg' => $e->getMessage(),
                'msgEn' => $e->getMessage(),
                'data' => null,
                'error' => 'http_exception',
            ];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return [
                'ok' => false,
                'code' => $response->status(),
                'msg' => 'Non-JSON response',
                'msgEn' => 'Non-JSON response',
                'data' => null,
                'raw' => mb_substr($response->body(), 0, 500),
                'error' => 'invalid_json',
            ];
        }

        $code = isset($json['code']) && is_numeric($json['code']) ? (int) $json['code'] : $response->status();

        return [
            'ok' => $code === 200,
            'code' => $code,
            'msg' => (string) ($json['msg'] ?? ''),
            'msgEn' => (string) ($json['msgEn'] ?? $json['msg'] ?? ''),
            'data' => $json['data'] ?? null,
            'http_status' => $response->status(),
            // Keep the raw body when GOFO refuses, so the real reason is never lost.
            'raw' => $code === 200 ? null : mb_substr($response->body(), 0, 600),
        ];
    }
}
