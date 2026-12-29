<?php

namespace App\Services\Shipping\Providers;

use Illuminate\Support\Facades\Http;

/** USPS Prices API v3 (direct from USPS, same OAuth app as tracking). Quote only. */
class UspsRateProvider extends RateProvider
{
    /** mailClass => [label, rateIndicator, typical days] */
    private const SERVICES = [
        'USPS_GROUND_ADVANTAGE' => ['USPS Ground Advantage', 'SP', '2-5'],
        'PRIORITY_MAIL' => ['USPS Priority Mail', 'SP', '1-3'],
        'PRIORITY_MAIL_EXPRESS' => ['USPS Priority Mail Express', 'PA', '1-2'],
    ];

    public function key(): string
    {
        return 'usps';
    }

    public function label(): string
    {
        return 'USPS API';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.usps.consumer_key')) !== '' && trim((string) config('services.usps.consumer_secret')) !== '';
    }

    public function quote(array $spec): array
    {
        $to = $spec['to'];
        if (strtoupper((string) ($to['country'] ?: 'US')) !== 'US') {
            throw new \RuntimeException('Domestic US only.');
        }
        $token = $this->token();
        $base = rtrim((string) config('services.usps.api_base', 'https://apis.usps.com'), '/');
        $priceType = strtoupper((string) config('services.label_studio.usps_price_type', 'RETAIL'));
        $lb = self::lb($spec);
        $from = substr(preg_replace('/\D/', '', (string) $spec['from']['zip']), 0, 5);
        $dest = substr(preg_replace('/\D/', '', (string) $to['zip']), 0, 5);

        $category = self::processingCategory($spec);
        $body = static fn (string $class, string $indicator, string $cat) => [
            'originZIPCode' => $from,
            'destinationZIPCode' => $dest,
            'weight' => $lb,
            'length' => (float) $spec['length'],
            'width' => (float) $spec['width'],
            'height' => (float) $spec['height'],
            'mailClass' => $class,
            'processingCategory' => $cat,
            'rateIndicator' => $indicator,
            'destinationEntryFacilityType' => 'NONE',
            'priceType' => $priceType,
        ];

        $responses = Http::pool(function ($pool) use ($base, $token, $body, $category) {
            foreach (self::SERVICES as $class => [$name, $indicator, $days]) {
                $pool->as($class)->withToken($token)->timeout(40)->acceptJson()->post($base.'/prices/v3/base-rates/search', $body($class, $indicator, $category));
            }
        });

        $out = [];
        $errors = [];
        foreach (self::SERVICES as $class => [$name, $indicator, $days]) {
            unset($usedCategory);
            $response = $responses[$class] ?? null;
            // Big parcels are not machinable. If USPS words the category differently, retry once with the other spelling.
            if ($category !== 'MACHINABLE' && $response instanceof \Illuminate\Http\Client\Response && ! $response->successful()
                && preg_match('/processing.?category|machinable|nonstandard/i', (string) $response->body()) === 1) {
                $alt = $category === 'NONSTANDARD' ? 'NON_MACHINABLE' : 'NONSTANDARD';
                $retry = Http::withToken($token)->timeout(40)->acceptJson()->post($base.'/prices/v3/base-rates/search', $body($class, $indicator, $alt));
                if ($retry->successful()) {
                    $response = $retry;
                    $usedCategory = $alt;
                }
            }
            if (! $response instanceof \Illuminate\Http\Client\Response || ! $response->successful()) {
                $errors[] = $name.': '.($response instanceof \Illuminate\Http\Client\Response ? mb_substr((string) ($response->json('error.message') ?? $response->json('message') ?? 'HTTP '.$response->status()), 0, 90) : 'no answer');

                continue;
            }
            $amount = self::money($response->json('totalBasePrice') ?? $response->json('rates.0.price'));
            if ($amount === null) {
                continue;
            }
            $out[] = $this->rate('usps', $name, $amount, [
                'service_code' => $class,
                'days' => $days,
                'can_buy' => $this->canBuy(),
                'ref' => ['mailClass' => $class, 'rateIndicator' => $indicator, 'processingCategory' => $usedCategory ?? $category],
            ]);
        }
        if ($out === [] && $errors !== []) {
            throw new \RuntimeException(implode(' | ', array_slice($errors, 0, 3)));
        }

        return $out;
    }

    /**
     * USPS only treats a parcel as machinable up to 22 x 18 x 15 in and 25 lb. Anything bigger must be priced as non-machinable,
     * otherwise USPS answers "Package was marked as machinable, but is nonstandard".
     *
     * @param  array<string, mixed>  $spec
     */
    private static function processingCategory(array $spec): string
    {
        $sides = [(float) $spec['length'], (float) $spec['width'], (float) $spec['height']];
        rsort($sides);
        $nonstandard = $sides[0] > 22 || $sides[1] > 18 || $sides[2] > 15 || self::lb($spec) > 25;

        return $nonstandard ? 'NONSTANDARD' : 'MACHINABLE';
    }

    /** Labels need the USPS payment account (EPS) ids from the USPS Business Customer Gateway. */
    public function canBuy(): bool
    {
        return $this->buyBlocker() === null;
    }

    public function buyBlocker(): ?string
    {
        $missing = [];
        foreach (['crid' => 'USPS_CRID', 'mid' => 'USPS_MID', 'eps' => 'USPS_EPS_ACCOUNT'] as $key => $env) {
            if ($this->account($key) === '') {
                $missing[] = $env;
            }
        }

        return $missing === [] ? null : 'Add '.implode(', ', $missing).' to .env to buy USPS labels directly (USPS Business Customer Gateway ids + payment account).';
    }

    /**
     * Step-by-step self test used by `php artisan usps:label-check`.
     *
     * @return list<array{step:string, ok:bool, detail:string}>
     */
    public function selfTest(): array
    {
        $steps = [];
        $push = function (string $step, bool $ok, string $detail) use (&$steps) {
            $steps[] = ['step' => $step, 'ok' => $ok, 'detail' => $detail];

            return $ok;
        };
        if (! $this->isConfigured()) {
            $push('Consumer key / secret', false, 'USPS_CONSUMER_KEY / USPS_CONSUMER_SECRET are empty.');

            return $steps;
        }
        $push('Consumer key / secret', true, 'present');
        try {
            $token = $this->token();
            $push('OAuth token', true, 'got a token');
        } catch (\Throwable $e) {
            $push('OAuth token', false, $e->getMessage());

            return $steps;
        }
        $blocker = $this->buyBlocker();
        $push('Payment account ids in .env', $blocker === null, $blocker ?? 'USPS_CRID, USPS_MID, USPS_EPS_ACCOUNT present');
        if ($blocker !== null) {
            return $steps;
        }
        $base = rtrim((string) config('services.usps.api_base', 'https://apis.usps.com'), '/');
        $acct = ['crid' => $this->account('crid'), 'mid' => $this->account('mid'), 'manifest' => $this->account('manifest_mid'), 'eps' => $this->account('eps')];
        $role = static fn (string $name) => ['roleName' => $name, 'CRID' => $acct['crid'], 'MID' => $acct['mid'], 'manifestMID' => $acct['manifest'] ?: $acct['mid'], 'accountType' => 'EPS', 'accountNumber' => $acct['eps']];
        try {
            $auth = $this->http(40)->withToken($token)->asJson()->post($base.'/payments/v3/payment-authorization', ['roles' => [$role('PAYER'), $role('LABEL_OWNER')]]);
            if ($auth->successful() && (string) $auth->json('paymentAuthorizationToken') !== '') {
                $push('Payment authorization', true, 'USPS accepted the payment account');
            } else {
                $push('Payment authorization', false, 'HTTP '.$auth->status().' '.mb_substr((string) $auth->body(), 0, 500));
            }
        } catch (\Throwable $e) {
            $push('Payment authorization', false, $e->getMessage());
        }

        return $steps;
    }

    private function account(string $key): string
    {
        return trim((string) config('services.label_studio.usps_'.$key, ''));
    }

    public function purchase(array $spec, array $rate): array
    {
        $ref = (array) ($rate['ref'] ?? []);
        if (empty($ref['mailClass'])) {
            throw new \RuntimeException('USPS rate is missing its mail class.');
        }
        if (! $this->canBuy()) {
            throw new \RuntimeException('USPS label purchase needs USPS_CRID, USPS_MID and USPS_EPS_ACCOUNT in .env.');
        }
        $base = rtrim((string) config('services.usps.api_base', 'https://apis.usps.com'), '/');
        $token = $this->token();
        $role = static fn (string $name, array $a) => [
            'roleName' => $name, 'CRID' => $a['crid'], 'MID' => $a['mid'], 'manifestMID' => $a['manifest'] ?: $a['mid'],
            'accountType' => 'EPS', 'accountNumber' => $a['eps'],
        ];
        $acct = ['crid' => $this->account('crid'), 'mid' => $this->account('mid'), 'manifest' => $this->account('manifest_mid'), 'eps' => $this->account('eps')];
        $auth = $this->http(40)->withToken($token)->asJson()->post($base.'/payments/v3/payment-authorization', [
            'roles' => [$role('PAYER', $acct), $role('LABEL_OWNER', $acct)],
        ]);
        if (! $auth->successful()) {
            throw self::failure($auth, 'USPS payment authorization');
        }
        $payToken = (string) $auth->json('paymentAuthorizationToken');
        if ($payToken === '') {
            throw new \RuntimeException('USPS did not return a payment authorization token.');
        }

        $addr = function (array $a, bool $isFrom) use ($spec) {
            [$first, $last] = self::splitName((string) ($a['name'] ?? ''), $isFrom ? 'Shipping' : 'Customer');
            $zip = preg_replace('/[^0-9\-]/', '', (string) ($a['zip'] ?? ''));

            return array_filter([
                'firstName' => $first, 'lastName' => $last, 'firm' => (string) ($a['company'] ?? ''),
                'streetAddress' => (string) ($a['street1'] ?? ''), 'secondaryAddress' => (string) ($a['street2'] ?? ''),
                'city' => (string) ($a['city'] ?? ''), 'state' => self::stateCode((string) ($a['state'] ?? '')),
                'ZIPCode' => substr($zip, 0, 5), 'ZIPPlus4' => strlen($zip) >= 10 ? substr($zip, 6, 4) : '',
            ], static fn ($v) => $v !== '');
        };
        $body = [
            'imageInfo' => ['imageType' => 'PDF', 'labelType' => '4X6LABEL', 'returnLabel' => false],
            'toAddress' => $addr($spec['to'], false),
            'fromAddress' => $addr($spec['from'], true),
            'packageDescription' => array_filter([
                'weightUOM' => 'lb', 'weight' => self::lb($spec), 'dimensionsUOM' => 'in',
                'length' => (float) $spec['length'], 'width' => (float) $spec['width'], 'height' => (float) $spec['height'],
                'mailClass' => $ref['mailClass'], 'rateIndicator' => $ref['rateIndicator'] ?? 'SP',
                'processingCategory' => (string) ($ref['processingCategory'] ?? self::processingCategory($spec)), 'destinationEntryFacilityType' => 'NONE',
                'mailingDate' => now()->toDateString(),
            ], static fn ($v) => $v !== '' && $v !== null),
        ];
        $resp = $this->http(60)->withToken($token)->withHeaders(['X-Payment-Authorization-Token' => $payToken])
            ->withOptions(['stream' => false])->asJson()->post($base.'/labels/v3/label', $body);
        if (! $resp->successful()) {
            throw self::failure($resp, 'USPS label');
        }
        [$meta, $pdf] = self::parseMultipart($resp->header('Content-Type'), $resp->body());
        $tracking = (string) (self::firstValue($meta, ['trackingNumber']) ?? '');
        if ($tracking === '' || $pdf === '') {
            throw new \RuntimeException('USPS answered but the label or tracking number was missing.');
        }

        return [
            'tracking' => $tracking,
            'label_url' => null,
            'label_base64' => base64_encode($pdf),
            'label_ext' => 'pdf',
            'cost' => self::money(self::firstValue($meta, ['postage', 'totalPostage'])) ?? ($rate['amount'] ?? null),
            'raw' => $meta,
        ];
    }

    /** multipart/mixed: a JSON metadata part and the label PDF part. @return array{0: array<string,mixed>, 1: string} */
    private static function parseMultipart(string $contentType, string $raw): array
    {
        if (! preg_match('/boundary="?([^";]+)"?/i', $contentType, $m)) {
            $json = json_decode($raw, true);

            return [is_array($json) ? $json : [], ''];
        }
        $meta = [];
        $pdf = '';
        foreach (explode('--'.$m[1], $raw) as $part) {
            $part = ltrim($part, "\r\n");
            if ($part === '' || str_starts_with($part, '--')) {
                continue;
            }
            $split = strpos($part, "\r\n\r\n");
            if ($split === false) {
                continue;
            }
            $headers = strtolower(substr($part, 0, $split));
            $content = substr($part, $split + 4);
            $content = preg_replace('/\r\n$/', '', $content);
            if (str_contains($headers, 'application/json')) {
                $json = json_decode($content, true);
                $meta = is_array($json) ? $json : $meta;
            } elseif (str_contains($headers, 'pdf') || str_contains($headers, 'octet-stream') || str_contains($headers, 'image')) {
                $pdf = str_contains($headers, 'base64') ? (string) base64_decode(trim($content), true) : $content;
            }
        }

        return [$meta, $pdf];
    }

    public function token(): string
    {
        return $this->cachedToken('label_studio_usps_token', function () {
            $base = rtrim((string) config('services.usps.api_base', 'https://apis.usps.com'), '/');
            $resp = $this->http(30)->asJson()->post($base.'/oauth2/v3/token', [
                'grant_type' => 'client_credentials',
                'client_id' => trim((string) config('services.usps.consumer_key')),
                'client_secret' => trim((string) config('services.usps.consumer_secret')),
            ]);
            if (! $resp->successful()) {
                throw self::failure($resp, 'USPS sign-in');
            }

            return [$resp->json('access_token'), (int) ($resp->json('expires_in') ?? 3600)];
        });
    }
}
