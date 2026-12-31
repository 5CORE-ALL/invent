<?php

namespace App\Services\Shipping;

use App\Services\Shipping\Providers\FedexRateProvider;
use App\Services\Shipping\Providers\GofoRateProvider;
use App\Services\Shipping\Providers\RateProvider;
use App\Services\Shipping\Providers\ShippoRateProvider;
use App\Services\Shipping\Providers\ShipStationRateProvider;
use App\Services\Shipping\Providers\UpsRateProvider;
use App\Services\Shipping\Providers\UspsRateProvider;
use App\Services\Shipping\Providers\VeeqoRateProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Asks every connected shipping API for a price on the same parcel and returns one list, cheapest first.
 */
class ShippingRateAggregator
{
    /** @return list<RateProvider> */
    public function providers(): array
    {
        return [
            app(VeeqoRateProvider::class),
            app(ShipStationRateProvider::class),
            app(ShippoRateProvider::class),
            app(UspsRateProvider::class),
            app(UpsRateProvider::class),
            app(FedexRateProvider::class),
            app(GofoRateProvider::class),
        ];
    }

    public function provider(string $key): ?RateProvider
    {
        foreach ($this->providers() as $provider) {
            if ($provider->key() === $key) {
                return $provider;
            }
        }

        return null;
    }

    /** @return list<array{key:string,label:string,configured:bool,can_buy:bool}> */
    public function providerStatus(): array
    {
        return array_map(static fn (RateProvider $p) => [
            'key' => $p->key(), 'label' => $p->label(), 'configured' => $p->isConfigured(), 'can_buy' => $p->canBuy(), 'buy_note' => $p->buyBlocker(),
        ], $this->providers());
    }

    /**
     * Turn loose form input into the strict spec the providers expect.
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, string>  $warehouse  ship-from fallback (Veeqo warehouse)
     * @return array<string, mixed>
     */
    public function normalize(array $in, array $warehouse = []): array
    {
        $str = static fn ($v): string => trim((string) ($v ?? ''));
        $to = (array) ($in['to'] ?? []);
        $from = (array) ($in['from'] ?? []);
        $cfg = (array) config('services.label_studio.ship_from', []);

        $pickFrom = static function (string $k) use ($from, $cfg, $warehouse, $str): string {
            foreach ([$from[$k] ?? null, $cfg[$k] ?? null, $warehouse[$k] ?? null] as $v) {
                if ($str($v) !== '') {
                    return $str($v);
                }
            }

            return '';
        };

        $weightOz = (float) ($in['weight_oz'] ?? 0);
        if ($weightOz <= 0 && isset($in['weight_lb'])) {
            $weightOz = (float) $in['weight_lb'] * 16;
        }
        $dims = [];
        $assumed = false;
        foreach (['length', 'width', 'height'] as $k) {
            $v = (float) ($in[$k] ?? 0);
            if ($v <= 0) {
                $v = 6.0;
                $assumed = true;
            }
            $dims[$k] = round($v, 2);
        }

        return [
            'from' => [
                'name' => $pickFrom('name'), 'company' => $pickFrom('company'), 'street1' => $pickFrom('street1'), 'street2' => $pickFrom('street2'),
                'city' => $pickFrom('city'), 'state' => $pickFrom('state'), 'zip' => $pickFrom('zip'), 'country' => $pickFrom('country') ?: 'US', 'phone' => $pickFrom('phone'),
            ],
            'to' => [
                'name' => $str($to['name'] ?? ''), 'street1' => $str($to['street1'] ?? ''), 'street2' => $str($to['street2'] ?? ''),
                'city' => $str($to['city'] ?? ''), 'state' => $str($to['state'] ?? ''), 'zip' => $str($to['zip'] ?? ''),
                'country' => strtoupper($str($to['country'] ?? '')) ?: 'US', 'phone' => $str($to['phone'] ?? ''), 'email' => $str($to['email'] ?? ''),
                'residential' => ! array_key_exists('residential', $to) || filter_var($to['residential'], FILTER_VALIDATE_BOOLEAN),
            ],
            'weight_oz' => round($weightOz, 2),
            'length' => $dims['length'], 'width' => $dims['width'], 'height' => $dims['height'],
            'assumed_dims' => $assumed,
            'value' => (float) ($in['value'] ?? 0),
            'allocation_id' => (int) ($in['allocation_id'] ?? 0),
            'order_id' => (string) ($in['order_id'] ?? ''),
            'order_number' => $str($in['order_number'] ?? ''),
        ];
    }

    /** @param array<string, mixed> $spec  @return list<string> problems that stop a quote */
    public function validate(array $spec): array
    {
        $bad = [];
        if ($spec['weight_oz'] <= 0) {
            $bad[] = 'Enter the parcel weight.';
        }
        if ($spec['to']['zip'] === '') {
            $bad[] = 'Destination ZIP is missing.';
        }
        if ($spec['from']['zip'] === '') {
            $bad[] = 'Ship-from ZIP is missing. Set SHIP_FROM_ZIP in .env or type it into the Ship-from box.';
        }

        return $bad;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{quote_id:string, rates:list<array<string,mixed>>, providers:array<string,array<string,mixed>>, spec:array<string,mixed>, cached:bool}
     */
    public function quote(array $spec, bool $fresh = false): array
    {
        $minutes = max(1, (int) config('services.label_studio.quote_cache_minutes', 10));
        $cacheKey = 'label_studio_quote_'.md5(json_encode([$spec['from'], $spec['to'], $spec['weight_oz'], $spec['length'], $spec['width'], $spec['height'], $spec['allocation_id']]));
        if (! $fresh) {
            $hit = Cache::get($cacheKey);
            if (is_array($hit) && isset($hit['quote_id'])) {
                $hit['cached'] = true;

                return $hit;
            }
        }

        @set_time_limit(180);
        $rates = [];
        $status = [];
        foreach ($this->providers() as $provider) {
            $row = ['key' => $provider->key(), 'label' => $provider->label(), 'configured' => $provider->isConfigured(), 'can_buy' => $provider->canBuy(), 'buy_note' => $provider->buyBlocker(), 'ok' => false, 'count' => 0, 'ms' => 0, 'error' => null];
            if (! $row['configured']) {
                $row['error'] = 'Not connected';
                $status[$provider->key()] = $row;

                continue;
            }
            $started = microtime(true);
            try {
                $got = $provider->quote($spec);
                $row['ok'] = true;
                $row['count'] = count($got);
                foreach ($got as $rate) {
                    $rates[] = $rate;
                }
            } catch (\Throwable $e) {
                $row['error'] = mb_substr($e->getMessage(), 0, 240);
            }
            $row['ms'] = (int) round((microtime(true) - $started) * 1000);
            $status[$provider->key()] = $row;
        }

        $quoteId = (string) Str::uuid();
        $result = [
            'quote_id' => $quoteId,
            'rates' => $this->rank($rates),
            'providers' => $status,
            'spec' => $spec,
            'cached' => false,
        ];
        Cache::put($cacheKey, $result, now()->addMinutes($minutes));
        Cache::put('label_studio_quote_id_'.$quoteId, $result, now()->addMinutes(45));

        return $result;
    }

    /**
     * One provider's prices, merged into a running quote. The page asks every provider at the same time and shows
     * each answer as it arrives instead of waiting for the slowest one.
     *
     * @param  array<string, mixed>  $spec
     * @return array{quote_id:string, rates:list<array<string,mixed>>, providers:list<array<string,mixed>>, spec:array<string,mixed>, done:int}
     */
    public function quoteProvider(array $spec, string $quoteId, string $providerKey, bool $fresh = false): array
    {
        $provider = $this->provider($providerKey);
        if (! $provider) {
            throw new \InvalidArgumentException('Unknown shipping provider.');
        }
        $minutes = max(1, (int) config('services.label_studio.quote_cache_minutes', 10));
        $specKey = md5(json_encode([$spec['from'], $spec['to'], $spec['weight_oz'], $spec['length'], $spec['width'], $spec['height'], $spec['allocation_id']]));
        $cacheKey = 'label_studio_pq_'.$specKey.'_'.$providerKey;

        $entry = $fresh ? null : Cache::get($cacheKey);
        if (! is_array($entry)) {
            @set_time_limit(120);
            $row = ['key' => $provider->key(), 'label' => $provider->label(), 'configured' => $provider->isConfigured(), 'can_buy' => $provider->canBuy(), 'buy_note' => $provider->buyBlocker(), 'ok' => false, 'count' => 0, 'ms' => 0, 'error' => null];
            $got = [];
            if (! $row['configured']) {
                $row['error'] = 'Not connected';
            } else {
                $started = microtime(true);
                try {
                    $got = $provider->quote($spec);
                    $row['ok'] = true;
                    $row['count'] = count($got);
                } catch (\Throwable $e) {
                    $row['error'] = mb_substr($e->getMessage(), 0, 240);
                }
                $row['ms'] = (int) round((microtime(true) - $started) * 1000);
            }
            $entry = ['row' => $row, 'rates' => $got];
            if ($row['ok']) {
                Cache::put($cacheKey, $entry, now()->addMinutes($minutes));
            }
        }

        // Every provider writes only its own answer (no shared list to overwrite), and the running quote is rebuilt from
        // all answers saved so far. Two providers answering at the same moment can no longer drop each other's rates.
        Cache::put('label_studio_qp_'.$quoteId.'_'.$providerKey, $entry, now()->addMinutes(45));
        Cache::put('label_studio_qspec_'.$quoteId, $spec, now()->addMinutes(45));

        return $this->assemble($quoteId, $spec);
    }

    /**
     * The running quote of a session, built from the answers of every provider that has replied.
     *
     * @param  array<string, mixed>|null  $spec
     * @return array<string, mixed>|null
     */
    private function assemble(string $quoteId, ?array $spec = null): ?array
    {
        $spec ??= Cache::get('label_studio_qspec_'.$quoteId);
        if (! is_array($spec)) {
            return null;
        }
        $all = [];
        $status = [];
        foreach ($this->providers() as $p) {
            $e = Cache::get('label_studio_qp_'.$quoteId.'_'.$p->key());
            if (! is_array($e) || ! isset($e['row'])) {
                continue;
            }
            $status[$p->key()] = $e['row'];
            foreach ((array) ($e['rates'] ?? []) as $rate) {
                $all[] = $rate;
            }
        }

        return [
            'quote_id' => $quoteId, 'spec' => $spec, 'cached' => false,
            'rates' => $this->rank($all), 'providers' => array_values($status), 'done' => count($status),
        ];
    }

    /** @return array<string, mixed>|null */
    public function quoteById(string $quoteId): ?array
    {
        $hit = Cache::get('label_studio_quote_id_'.$quoteId); // a full quote (all providers asked in one go)
        if (is_array($hit)) {
            return $hit;
        }

        return $this->assemble($quoteId); // a progressive quote (providers answered one by one)
    }

    /**
     * Cheapest first, with the gap to the cheapest and per-carrier winners marked.
     *
     * @param  list<array<string, mixed>>  $rates
     * @return list<array<string, mixed>>
     */
    private function rank(array $rates): array
    {
        $rates = array_values(array_filter($rates, static fn ($r) => is_numeric($r['amount'] ?? null) && (float) $r['amount'] > 0));
        // Same price: the carrier's own API (USPS first) beats a reseller app, and buyable beats quote-only.
        $priority = ['usps' => 0, 'ups' => 1, 'fedex' => 2, 'gofo' => 3, 'veeqo' => 5, 'shipstation' => 6, 'shippo' => 7];
        usort($rates, static function ($a, $b) use ($priority) {
            $c = round((float) $a['amount'], 2) <=> round((float) $b['amount'], 2);
            if ($c !== 0) {
                return $c;
            }
            $c = (int) empty($a['can_buy']) <=> (int) empty($b['can_buy']);
            if ($c !== 0) {
                return $c;
            }
            $c = ($priority[$a['provider']] ?? 9) <=> ($priority[$b['provider']] ?? 9);

            return $c !== 0 ? $c : strcmp((string) $a['carrier'].$a['service'], (string) $b['carrier'].$b['service']);
        });

        // Same carrier + service + provider twice: keep the cheaper one.
        $seen = [];
        $unique = [];
        foreach ($rates as $rate) {
            $sig = $rate['provider'].'|'.$rate['carrier'].'|'.strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $rate['service']));
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $unique[] = $rate;
        }
        $rates = $unique;
        if ($rates === []) {
            return [];
        }

        $min = (float) $rates[0]['amount'];
        $max = (float) end($rates)['amount'];
        $carrierBest = [];
        foreach ($rates as $i => &$rate) {
            $rate['id'] = substr(md5($rate['provider'].'|'.$rate['carrier'].'|'.$rate['service_code'].'|'.$rate['service']), 0, 14);
            $rate['rank'] = $i + 1;
            $rate['is_best'] = $i === 0;
            $rate['delta'] = round((float) $rate['amount'] - $min, 2);
            $rate['pct'] = $max > 0 ? round(((float) $rate['amount'] / $max) * 100) : 100;
            $rate['carrier_best'] = ! isset($carrierBest[$rate['carrier']]);
            $carrierBest[$rate['carrier']] = true;
        }
        unset($rate);

        return $rates;
    }
}
