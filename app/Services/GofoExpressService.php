<?php

namespace App\Services;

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

    /** Hubs GOFO accepts parcels at (the "entry port"). */
    public const ENTRY_PORTS = ['ATL', 'CLT', 'DEN', 'DFW', 'EWR', 'IAH', 'JFK', 'LAX', 'MIA', 'ORD', 'SEA', 'SFO', 'SLC'];

    /**
     * GOFO refuses estimates and orders without an entry port. GOFO_ENTRY_PORT in .env wins; otherwise the hub
     * nearest the ship-from state is used.
     *
     * @param  array<string, mixed>  $from  warehouse address (needs 'state')
     */
    public function entryPort(array $from = []): string
    {
        $set = strtoupper(trim((string) config('services.gofo.entry_port', '')));
        if ($set !== '') {
            return $set;
        }
        $names = ['ALABAMA' => 'AL', 'ALASKA' => 'AK', 'ARIZONA' => 'AZ', 'ARKANSAS' => 'AR', 'CALIFORNIA' => 'CA', 'COLORADO' => 'CO', 'CONNECTICUT' => 'CT', 'DELAWARE' => 'DE', 'FLORIDA' => 'FL', 'GEORGIA' => 'GA', 'HAWAII' => 'HI', 'IDAHO' => 'ID', 'ILLINOIS' => 'IL', 'INDIANA' => 'IN', 'IOWA' => 'IA', 'KANSAS' => 'KS', 'KENTUCKY' => 'KY', 'LOUISIANA' => 'LA', 'MAINE' => 'ME', 'MARYLAND' => 'MD', 'MASSACHUSETTS' => 'MA', 'MICHIGAN' => 'MI', 'MINNESOTA' => 'MN', 'MISSISSIPPI' => 'MS', 'MISSOURI' => 'MO', 'MONTANA' => 'MT', 'NEBRASKA' => 'NE', 'NEVADA' => 'NV', 'NEW HAMPSHIRE' => 'NH', 'NEW JERSEY' => 'NJ', 'NEW MEXICO' => 'NM', 'NEW YORK' => 'NY', 'NORTH CAROLINA' => 'NC', 'NORTH DAKOTA' => 'ND', 'OHIO' => 'OH', 'OKLAHOMA' => 'OK', 'OREGON' => 'OR', 'PENNSYLVANIA' => 'PA', 'RHODE ISLAND' => 'RI', 'SOUTH CAROLINA' => 'SC', 'SOUTH DAKOTA' => 'SD', 'TENNESSEE' => 'TN', 'TEXAS' => 'TX', 'UTAH' => 'UT', 'VERMONT' => 'VT', 'VIRGINIA' => 'VA', 'WASHINGTON' => 'WA', 'WEST VIRGINIA' => 'WV', 'WISCONSIN' => 'WI', 'WYOMING' => 'WY'];
        $state = strtoupper(trim((string) ($from['state'] ?? '')));
        $state = $names[$state] ?? $state;
        $byState = [
            'CA' => 'LAX', 'NV' => 'LAX', 'AZ' => 'LAX', 'HI' => 'LAX', 'NM' => 'LAX',
            'OR' => 'SEA', 'WA' => 'SEA', 'ID' => 'SEA', 'AK' => 'SEA', 'MT' => 'SEA',
            'UT' => 'SLC', 'WY' => 'SLC', 'CO' => 'DEN', 'NE' => 'DEN', 'KS' => 'DEN', 'SD' => 'DEN', 'ND' => 'DEN',
            'TX' => 'DFW', 'OK' => 'DFW', 'AR' => 'DFW', 'LA' => 'IAH',
            'IL' => 'ORD', 'IN' => 'ORD', 'WI' => 'ORD', 'MN' => 'ORD', 'IA' => 'ORD', 'MO' => 'ORD', 'MI' => 'ORD', 'OH' => 'ORD', 'KY' => 'ORD',
            'GA' => 'ATL', 'AL' => 'ATL', 'MS' => 'ATL', 'TN' => 'ATL', 'SC' => 'CLT', 'NC' => 'CLT', 'VA' => 'CLT', 'WV' => 'CLT',
            'FL' => 'MIA',
            'NJ' => 'EWR', 'PA' => 'EWR', 'DE' => 'EWR', 'MD' => 'EWR', 'DC' => 'EWR',
            'NY' => 'JFK', 'CT' => 'JFK', 'RI' => 'JFK', 'MA' => 'JFK', 'VT' => 'JFK', 'NH' => 'JFK', 'ME' => 'JFK',
        ];

        return $byState[$state] ?? 'LAX';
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

        return $this->request('POST', '/open-api/v2/order/create', $payload);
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
