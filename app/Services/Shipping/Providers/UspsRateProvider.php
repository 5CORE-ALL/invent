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

        $responses = Http::pool(function ($pool) use ($base, $token, $spec, $lb, $from, $dest, $priceType) {
            foreach (self::SERVICES as $class => [$name, $indicator, $days]) {
                $pool->as($class)->withToken($token)->timeout(40)->acceptJson()->post($base.'/prices/v3/base-rates/search', [
                    'originZIPCode' => $from,
                    'destinationZIPCode' => $dest,
                    'weight' => $lb,
                    'length' => (float) $spec['length'],
                    'width' => (float) $spec['width'],
                    'height' => (float) $spec['height'],
                    'mailClass' => $class,
                    'processingCategory' => 'MACHINABLE',
                    'rateIndicator' => $indicator,
                    'destinationEntryFacilityType' => 'NONE',
                    'priceType' => $priceType,
                ]);
            }
        });

        $out = [];
        $errors = [];
        foreach (self::SERVICES as $class => [$name, $indicator, $days]) {
            $response = $responses[$class] ?? null;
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
                'can_buy' => false,
            ]);
        }
        if ($out === [] && $errors !== []) {
            throw new \RuntimeException(implode(' | ', array_slice($errors, 0, 3)));
        }

        return $out;
    }

    private function token(): string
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
