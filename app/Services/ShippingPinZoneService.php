<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ShippingPinZoneService
{
    public const ORIGIN_ZIP = '43311';

    /** Bellefontaine, OH — origin warehouse postal. */
    private const ORIGIN_LAT = 40.3605;

    private const ORIGIN_LNG = -83.7571;

    /**
     * Resolve state + shipping zone from a destination ZIP/pin.
     * Zone is derived from distance (miles) from origin ZIP 43311.
     *
     * @return array{pin_code: string, state: ?string, state_abbr: ?string, zone: ?string, distance_miles: ?float, place: ?string}
     */
    public function lookup(string $pinCode): array
    {
        $pin = $this->normalizeZip($pinCode);
        if ($pin === '' || strlen($pin) < 3) {
            return $this->resultFromPlace($pin, null);
        }

        return $this->resultFromPlace($pin, $this->fetchUsZipPlace($pin));
    }

    /**
     * Same as lookup(), for many pins at once. Uncached ZIPs are requested together.
     *
     * @param  list<string>  $pinCodes
     * @return array<string, array{pin_code: string, state: ?string, state_abbr: ?string, zone: ?string, distance_miles: ?float, place: ?string}>
     */
    public function lookupMany(array $pinCodes): array
    {
        $result = [];
        $need = [];
        foreach ($pinCodes as $pinCode) {
            $pin = $this->normalizeZip((string) $pinCode);
            if ($pin === '' || isset($result[$pin]) || isset($need[$pin])) {
                continue;
            }
            $key = 'shipping_pin_zone_us_'.$pin;
            if (Cache::has($key)) {
                $cached = Cache::get($key);
                $result[$pin] = $this->resultFromPlace($pin, is_array($cached) ? $cached : null);

                continue;
            }
            $need[$pin] = $pin;
        }

        if ($need === []) {
            return $result;
        }

        try {
            $responses = Http::pool(function ($pool) use ($need) {
                $requests = [];
                foreach ($need as $zip) {
                    $requests[] = $pool->as($zip)->timeout(4)->acceptJson()->get('https://api.zippopotam.us/us/'.$zip);
                }

                return $requests;
            });
        } catch (\Throwable $e) {
            Log::warning('Shipping pin batch lookup failed', ['error' => $e->getMessage()]);
            $responses = [];
        }

        foreach ($need as $zip) {
            $place = null;
            $response = $responses[$zip] ?? null;
            if ($response instanceof Response && $response->successful()) {
                $places = $response->json('places');
                if (is_array($places) && isset($places[0]) && is_array($places[0])) {
                    $place = $places[0];
                    Cache::put('shipping_pin_zone_us_'.$zip, $place, now()->addDays(30));
                }
            }
            $result[$zip] = $this->resultFromPlace($zip, $place);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $place
     * @return array{pin_code: string, state: ?string, state_abbr: ?string, zone: ?string, distance_miles: ?float, place: ?string}
     */
    private function resultFromPlace(string $pin, ?array $place): array
    {
        $empty = [
            'pin_code' => $pin,
            'state' => null,
            'state_abbr' => null,
            'zone' => null,
            'distance_miles' => null,
            'place' => null,
        ];

        if ($pin === '' || strlen($pin) < 3 || $place === null) {
            return $empty;
        }

        $lat = (float) ($place['latitude'] ?? 0);
        $lng = (float) ($place['longitude'] ?? 0);
        $miles = $this->haversineMiles(self::ORIGIN_LAT, self::ORIGIN_LNG, $lat, $lng);
        $stateAbbr = strtoupper(trim((string) ($place['state abbreviation'] ?? '')));

        return [
            'pin_code' => $pin,
            'state' => $place['state'] ?? null,
            'state_abbr' => $stateAbbr !== '' ? $stateAbbr : null,
            'zone' => $this->zoneFromDistance($miles, $stateAbbr),
            'distance_miles' => round($miles, 1),
            'place' => $place['place name'] ?? null,
        ];
    }

    public function normalizeZip(string $pinCode): string
    {
        $pin = strtoupper(trim($pinCode));
        // Keep ZIP+4 as 5-digit base for lookup.
        if (preg_match('/^(\d{5})(?:-\d{4})?$/', $pin, $m)) {
            return $m[1];
        }

        return preg_replace('/\s+/', '', $pin) ?? '';
    }

    /**
     * USPS-style zone bands by approximate mileage from origin.
     */
    public function zoneFromDistance(float $miles, ?string $stateAbbr = null): string
    {
        $abbr = strtoupper(trim((string) $stateAbbr));
        if (in_array($abbr, ['AK', 'HI', 'PR', 'GU', 'VI', 'AS', 'MP'], true)) {
            return 'Zone 9';
        }

        if ($miles <= 50) {
            return 'Zone 1';
        }
        if ($miles <= 150) {
            return 'Zone 2';
        }
        if ($miles <= 300) {
            return 'Zone 3';
        }
        if ($miles <= 600) {
            return 'Zone 4';
        }
        if ($miles <= 1000) {
            return 'Zone 5';
        }
        if ($miles <= 1400) {
            return 'Zone 6';
        }
        if ($miles <= 1800) {
            return 'Zone 7';
        }

        return 'Zone 8';
    }

    private function haversineMiles(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 3958.8; // miles
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earthRadius * asin(min(1, sqrt($a)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchUsZipPlace(string $zip): ?array
    {
        $cacheKey = 'shipping_pin_zone_us_'.$zip;

        return Cache::remember($cacheKey, now()->addDays(30), function () use ($zip) {
            try {
                $response = Http::timeout(8)
                    ->acceptJson()
                    ->get('https://api.zippopotam.us/us/'.$zip);

                if (! $response->successful()) {
                    return null;
                }

                $places = $response->json('places');
                if (! is_array($places) || $places === []) {
                    return null;
                }

                return $places[0];
            } catch (\Throwable $e) {
                Log::warning('Shipping pin lookup failed', [
                    'zip' => $zip,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }
        });
    }
}
