<?php

namespace App\Services\Shipping\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * One shipping API that can price a parcel (and, for some providers, buy the label).
 *
 * Shipment spec (plain array, built by ShippingRateAggregator::normalize):
 *   from: name, company, street1, street2, city, state, zip, country, phone
 *   to:   name, street1, street2, city, state, zip, country, phone, email, residential(bool)
 *   weight_oz, length, width, height (inches), value (declared USD), allocation_id (Veeqo), order_number
 *
 * Each rate returned by quote():
 *   provider, carrier (usps|ups|fedex|dhl|gofo|other), carrier_name, service, service_code,
 *   amount (float USD), currency, days (string|null), can_buy (bool), ref (provider specific data used to buy)
 */
abstract class RateProvider
{
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function isConfigured(): bool;

    /** True when this provider can also buy the label (not just quote it). */
    public function canBuy(): bool
    {
        return false;
    }

    /** Why labels cannot be bought from this API yet (null = ready). Shown in the page. */
    public function buyBlocker(): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return list<array<string, mixed>>
     *
     * @throws \RuntimeException with a short human readable reason when the provider refuses the quote
     */
    abstract public function quote(array $spec): array;

    /**
     * Buy the label for a rate previously returned by quote().
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $rate
     * @return array{tracking: string, label_url: ?string, label_base64: ?string, label_ext?: string, cost: ?float, raw: mixed}
     */
    public function purchase(array $spec, array $rate): array
    {
        throw new \RuntimeException($this->label().' can only quote rates here. Buy this service through Veeqo, ShipStation or Shippo.');
    }

    protected function http(int $timeout = 40): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withoutVerifying()->timeout($timeout)->connectTimeout(10)->acceptJson();
    }

    /** OAuth token cached until shortly before it expires. */
    protected function cachedToken(string $cacheKey, callable $fetch): string
    {
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        [$token, $ttl] = $fetch();
        $token = (string) $token;
        if ($token === '') {
            throw new \RuntimeException('Could not sign in (no access token returned).');
        }
        Cache::put($cacheKey, $token, max(60, (int) $ttl - 120));

        return $token;
    }

    public static function money(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value['amount'] ?? $value['MonetaryValue'] ?? null;
        }
        if (is_string($value)) {
            $value = preg_replace('/[^0-9.\-]/', '', $value);
        }

        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    public static function carrierKey(string $text): string
    {
        $t = strtolower($text);
        return match (true) {
            str_contains($t, 'usps'), str_contains($t, 'stamps'), str_contains($t, 'postal') => 'usps',
            str_contains($t, 'fedex'), str_contains($t, 'federal express') => 'fedex',
            str_contains($t, 'ups') => 'ups',
            str_contains($t, 'dhl') => 'dhl',
            str_contains($t, 'gofo') => 'gofo',
            str_contains($t, 'ontrac') => 'ontrac',
            str_contains($t, 'amazon') => 'amazon',
            default => 'other',
        };
    }

    public static function carrierName(string $key, string $fallback = ''): string
    {
        return match ($key) {
            'usps' => 'USPS',
            'ups' => 'UPS',
            'fedex' => 'FedEx',
            'dhl' => 'DHL',
            'gofo' => 'GOFO',
            'ontrac' => 'OnTrac',
            'amazon' => 'Amazon Shipping',
            default => $fallback !== '' ? ucwords(str_replace(['_', '-'], ' ', $fallback)) : 'Other',
        };
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function rate(string $carrierText, string $service, ?float $amount, array $extra = []): array
    {
        $key = self::carrierKey($carrierText);

        return array_merge([
            'provider' => $this->key(),
            'provider_name' => $this->label(),
            'carrier' => $key,
            'carrier_name' => self::carrierName($key, $carrierText),
            'service' => $service,
            'service_code' => '',
            'amount' => $amount,
            'currency' => 'USD',
            'days' => null,
            'can_buy' => $this->canBuy(),
            'ref' => [],
        ], $extra);
    }

    /** @param array<string, mixed> $spec */
    protected static function lb(array $spec): float
    {
        return max(0.01, round(((float) ($spec['weight_oz'] ?? 0)) / 16, 3));
    }

    /** @param array<string, mixed> $spec */
    protected static function oz(array $spec): float
    {
        return max(0.1, round((float) ($spec['weight_oz'] ?? 0), 2));
    }

    /** Digits only phone for carriers that insist on one; the recipient's, else the ship-from phone. */
    protected static function phone(array $spec, string $side = 'to'): string
    {
        foreach ([$spec[$side]['phone'] ?? '', $spec['from']['phone'] ?? '', $spec['to']['phone'] ?? ''] as $p) {
            $digits = preg_replace('/\D/', '', (string) $p);
            if (strlen($digits) >= 10) {
                return substr($digits, -10);
            }
        }

        return '';
    }

    /** @return array{0:string,1:string} first and last name */
    protected static function splitName(string $name, string $fallback = 'Customer'): array
    {
        $name = trim($name) !== '' ? trim($name) : $fallback;
        $parts = preg_split('/\s+/', $name, 2);

        return [$parts[0], $parts[1] ?? '.'];
    }

    /** First tracking-like value found anywhere in a decoded response. */
    protected static function firstValue(mixed $data, array $keys): ?string
    {
        if (! is_array($data)) {
            return null;
        }
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && (string) $data[$key] !== '') {
                return (string) $data[$key];
            }
        }
        foreach ($data as $child) {
            $hit = self::firstValue($child, $keys);
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * Two letter US state code from "California" / "CA".
     */
    public static function stateCode(string $state): string
    {
        $state = trim($state);
        if (strlen($state) === 2) {
            return strtoupper($state);
        }
        static $map = [
            'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA', 'colorado' => 'CO',
            'connecticut' => 'CT', 'delaware' => 'DE', 'district of columbia' => 'DC', 'florida' => 'FL', 'georgia' => 'GA',
            'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA', 'kansas' => 'KS',
            'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME', 'maryland' => 'MD', 'massachusetts' => 'MA',
            'michigan' => 'MI', 'minnesota' => 'MN', 'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT',
            'nebraska' => 'NE', 'nevada' => 'NV', 'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM',
            'new york' => 'NY', 'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK',
            'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI', 'south carolina' => 'SC', 'south dakota' => 'SD',
            'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA',
            'west virginia' => 'WV', 'wisconsin' => 'WI', 'wyoming' => 'WY', 'puerto rico' => 'PR',
        ];

        return $map[strtolower($state)] ?? strtoupper(substr($state, 0, 2));
    }

    /** Short reason from a failed HTTP response. */
    protected static function failure(\Illuminate\Http\Client\Response $response, string $what): \RuntimeException
    {
        $json = $response->json();
        $msg = '';
        if (is_array($json)) {
            $msg = (string) ($json['message'] ?? $json['Message'] ?? $json['error_description'] ?? $json['error'] ?? '');
            if ($msg === '' && isset($json['errors'][0])) {
                $first = $json['errors'][0];
                $msg = is_array($first) ? (string) ($first['message'] ?? $first['code'] ?? json_encode($first)) : (string) $first;
            }
            if ($msg === '' && isset($json['response']['errors'][0]['message'])) {
                $msg = (string) $json['response']['errors'][0]['message'];
            }
            if ($msg === '' && isset($json['error_messages'][0])) {
                $msg = (string) $json['error_messages'][0];
            }
        }
        if ($msg === '') {
            $msg = mb_substr(trim((string) $response->body()), 0, 180);
        }

        return new \RuntimeException($what.' HTTP '.$response->status().($msg !== '' ? ': '.$msg : ''));
    }
}
