<?php

namespace App\Services\MarketplaceManager;

use App\Support\Marketplace\ListingCountsEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Every offer on a Mirakl MCM shop (OF21 with inactive offers), keyed by shop_sku,
 * product_sku and UPC. Source of truth for Listed / Missing L on Macy's, Best Buy
 * and Purchasing Power.
 */
class MiraklMcmOfferIndex
{
    /** config('services.<key>') per channel */
    public const CHANNELS = [
        'macy' => 'macy',
        'bestbuy' => 'bestbuy',
        'purchasingpower' => 'purchasingpower',
    ];

    private const FRESH_MINUTES = 30;

    public ?string $lastError = null;

    public static function configKey(string $channel): ?string
    {
        $c = strtolower(str_replace([' ', '-', '_', "'"], '', trim($channel)));

        return match ($c) {
            'macy', 'macys' => 'macy',
            'bestbuy', 'bestbuyusa' => 'bestbuy',
            'purchasingpower' => 'purchasingpower',
            default => null,
        };
    }

    public static function cacheKey(string $configKey): string
    {
        return 'mirakl.mcm.offer_index.v1.'.$configKey;
    }

    /**
     * Put one offer into the saved index right after a publish, so Listed / Missing L follow it at once
     * instead of waiting for the next full OF21 read.
     *
     * @param  list<string>  $reasons
     */
    public static function noteOffer(string $channel, string $shopSku, bool $active, string $upc = '', array $reasons = []): void
    {
        $key = self::configKey($channel);
        $shopSku = trim($shopSku);
        if ($key === null || $shopSku === '') {
            return;
        }
        try {
            $index = Cache::get(self::cacheKey($key));
            if (! is_array($index) || ! isset($index['offers']) || ! is_array($index['offers'])) {
                return;
            }
            $entry = ['shop_sku' => $shopSku, 'product_sku' => '', 'upc' => $upc, 'active' => $active, 'state' => '', 'reasons' => $reasons];
            $replaced = false;
            foreach ($index['offers'] as $i => $offer) {
                if (strcasecmp((string) ($offer['shop_sku'] ?? ''), $shopSku) === 0) {
                    $index['offers'][$i] = array_merge($offer, $entry, ['product_sku' => (string) ($offer['product_sku'] ?? '')]);
                    $replaced = true;
                    break;
                }
            }
            if (! $replaced) {
                $index['offers'][] = $entry;
            }
            Cache::put(self::cacheKey($key), $index, now()->addDays(7));
        } catch (\Throwable $e) {
            Log::debug('MiraklMcmOfferIndex::noteOffer failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{fetched_at: string, offers: list<array{shop_sku: string, product_sku: string, upc: string, active: bool, state: string, reasons?: list<string>}>}|null
     */
    public function get(string $channel, bool $refreshIfStale = true): ?array
    {
        $key = self::configKey($channel);
        if ($key === null) {
            return null;
        }
        $cached = Cache::get(self::cacheKey($key));
        $fresh = is_array($cached)
            && isset($cached['fetched_at'])
            && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($cached['fetched_at'])) < self::FRESH_MINUTES;
        if ($fresh || ! $refreshIfStale) {
            return is_array($cached) ? $cached : null;
        }

        return $this->refresh($channel) ?? (is_array($cached) ? $cached : null);
    }

    /**
     * @return array{fetched_at: string, offers: list<array<string, mixed>>}|null  null when MCM could not be read completely
     */
    public function refresh(string $channel): ?array
    {
        $key = self::configKey($channel);
        if ($key === null) {
            return null;
        }
        $this->lastError = null;
        $apiKey = trim((string) config('services.'.$key.'.mcm_api_key', ''));
        $baseUrl = rtrim((string) config('services.'.$key.'.mcm_base_url', ''), '/');
        if ($apiKey === '' || $baseUrl === '') {
            $this->lastError = 'services.'.$key.'.mcm_api_key or mcm_base_url is empty';

            return null;
        }

        $shopId = config('services.'.$key.'.shop_id');
        $offers = [];
        $offset = 0;
        $max = 100;

        try {
            do {
                $params = ['max' => $max, 'offset' => $offset, 'include_inactive_offers' => 'true'];
                if ($shopId !== null && $shopId !== '') {
                    $params['shop_id'] = (int) $shopId;
                }

                $response = null;
                for ($attempt = 1; $attempt <= 5; $attempt++) {
                    $response = Http::withoutVerifying()
                        ->withHeaders(['Authorization' => $apiKey, 'Accept' => 'application/json'])
                        ->timeout(60)
                        ->get($baseUrl.'/api/offers', $params);
                    if ($response->status() !== 429) {
                        break;
                    }
                    sleep(min(30, 3 * $attempt));
                }
                if (! $response || ! $response->successful()) {
                    $this->lastError = 'OF21 HTTP '.($response?->status() ?? 0).' at offset '.$offset.': '.substr((string) $response?->body(), 0, 200);
                    Log::warning('MiraklMcmOfferIndex: OF21 failed', ['channel' => $key, 'status' => $response?->status(), 'offset' => $offset]);

                    return null;
                }

                $page = $response->json('offers') ?? [];
                $total = (int) ($response->json('total_count') ?? 0);
                foreach (is_array($page) ? $page : [] as $offer) {
                    if (! is_array($offer)) {
                        continue;
                    }
                    $upc = '';
                    foreach ($offer['product_references'] ?? [] as $ref) {
                        if (is_array($ref) && strcasecmp((string) ($ref['reference_type'] ?? ''), 'UPC') === 0) {
                            $upc = trim((string) ($ref['reference'] ?? ''));
                            break;
                        }
                    }
                    $reasons = [];
                    foreach (is_array($offer['inactivity_reasons'] ?? null) ? $offer['inactivity_reasons'] : [] as $reason) {
                        $reason = strtoupper(trim((string) $reason));
                        if ($reason !== '') {
                            $reasons[] = $reason;
                        }
                    }
                    $offers[] = [
                        'shop_sku' => trim((string) ($offer['shop_sku'] ?? '')),
                        'product_sku' => trim((string) ($offer['product_sku'] ?? '')),
                        'upc' => $upc,
                        'active' => filter_var($offer['active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'state' => trim((string) ($offer['state_code'] ?? '')),
                        // Why an inactive offer is inactive (PRODUCT_STATUS_REJECTED, ZERO_QUANTITY, ...).
                        'reasons' => $reasons,
                    ];
                }

                $fetched = is_array($page) ? count($page) : 0;
                $offset += $max;
                $hasMore = $fetched >= $max && ($total === 0 || $offset < $total);
                if ($hasMore) {
                    usleep(500000);
                }
            } while ($hasMore);
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            Log::warning('MiraklMcmOfferIndex: exception', ['channel' => $key, 'error' => $e->getMessage()]);

            return null;
        }

        // OF21 does not always return every inactive offer; the OF51 export does. Add the offers only OF51 knows
        // about so inactive offers show as "page created" instead of Missing L.
        if ($offers !== []) {
            $offers = $this->mergeOf51Offers($offers, $apiKey, $baseUrl, $shopId);
        }
        if ($offers === []) {
            $this->lastError = 'OF21 returned no offers';

            return null;
        }

        $index = ['fetched_at' => now()->toIso8601String(), 'offers' => $offers];
        Cache::put(self::cacheKey($key), $index, now()->addDays(7));

        return $index;
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     * @return list<array<string, mixed>>
     */
    private function mergeOf51Offers(array $offers, string $apiKey, string $baseUrl, mixed $shopId): array
    {
        try {
            $params = ['include_inactive_offers' => 'true'];
            if ($shopId !== null && $shopId !== '') {
                $params['shop_id'] = (int) $shopId;
            }
            $response = Http::withoutVerifying()
                ->withHeaders(['Authorization' => $apiKey, 'Accept' => 'text/csv, application/json, */*'])
                ->timeout(120)
                ->get($baseUrl.'/api/offers/export', $params);
            $body = (string) $response->body();
            if (! $response->successful() || $body === '' || str_starts_with(ltrim($body), '{') || str_starts_with(ltrim($body), '[')) {
                return $offers;
            }

            $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
            $headerLine = (string) array_shift($lines);
            $delimiter = substr_count($headerLine, ';') > substr_count($headerLine, ',') ? ';' : ',';
            $headers = array_map(static fn ($h) => strtolower(str_replace([' ', '_'], '-', trim((string) $h))), str_getcsv($headerLine, $delimiter));
            $col = static function (array $aliases) use ($headers): ?int {
                foreach ($headers as $i => $h) {
                    if (in_array($h, $aliases, true)) {
                        return (int) $i;
                    }
                }

                return null;
            };
            $skuIdx = $col(['shop-sku', 'shopsku', 'sku', 'offer-sku']);
            $activeIdx = $col(['active', 'activated']);
            if ($skuIdx === null) {
                return $offers;
            }
            $productIdx = $col(['product-sku', 'product-id', 'productsku']);
            $upcIdx = $col(['upc', 'ean', 'gtin', 'product-reference', 'product-references']);
            $reasonIdx = $col(['inactivity-reasons', 'inactive-reasons', 'inactivity-reason']);
            $stateIdx = $col(['state-code', 'offer-state-code', 'offer-state']);

            $known = [];
            foreach ($offers as $o) {
                $known[strtoupper((string) ($o['shop_sku'] ?? ''))] = true;
            }
            $added = 0;
            foreach ($lines as $line) {
                if (trim((string) $line) === '') {
                    continue;
                }
                $cols = str_getcsv((string) $line, $delimiter);
                $sku = trim((string) ($cols[$skuIdx] ?? ''));
                if ($sku === '' || isset($known[strtoupper($sku)])) {
                    continue;
                }
                $rawActive = strtolower(trim((string) ($activeIdx !== null ? ($cols[$activeIdx] ?? '') : '')));
                $reasons = [];
                if ($reasonIdx !== null) {
                    foreach (preg_split('/[|,]/', (string) ($cols[$reasonIdx] ?? '')) ?: [] as $r) {
                        $r = strtoupper(trim((string) $r));
                        if ($r !== '') {
                            $reasons[] = $r;
                        }
                    }
                }
                $known[strtoupper($sku)] = true;
                $offers[] = [
                    'shop_sku' => $sku,
                    'product_sku' => $productIdx !== null ? trim((string) ($cols[$productIdx] ?? '')) : '',
                    'upc' => $upcIdx !== null ? trim((string) ($cols[$upcIdx] ?? '')) : '',
                    'active' => in_array($rawActive, ['true', '1', 'yes', 'active', 'y'], true),
                    'state' => $stateIdx !== null ? trim((string) ($cols[$stateIdx] ?? '')) : '',
                    'reasons' => $reasons,
                ];
                $added++;
            }
            if ($added > 0) {
                Log::info('MiraklMcmOfferIndex: OF51 added offers missing from OF21', ['count' => $added]);
            }
        } catch (\Throwable $e) {
            Log::debug('MiraklMcmOfferIndex: OF51 merge failed', ['error' => $e->getMessage()]);
        }

        return $offers;
    }
    /**
     * Active offers first, so a key shared by an active and an inactive offer maps to the active one.
     *
     * @param  array{offers: list<array<string, mixed>>}  $index
     * @return list<array<string, mixed>>
     */
    private static function activeFirst(array $index): array
    {
        $offers = $index['offers'] ?? [];
        usort($offers, static fn ($a, $b) => (int) empty($a['active']) <=> (int) empty($b['active']));

        return $offers;
    }

    /**
     * Match keys of every offer (shop SKU and Mirakl product SKU) => shop_sku.
     *
     * @param  array{offers: list<array<string, mixed>>}  $index
     * @return array<string, string>
     */
    public static function skuKeyMap(array $index): array
    {
        $map = [];
        foreach (self::activeFirst($index) as $offer) {
            $shopSku = (string) ($offer['shop_sku'] ?? '');
            foreach ([$shopSku, (string) ($offer['product_sku'] ?? '')] as $sku) {
                if ($sku === '') {
                    continue;
                }
                foreach (ListingCountsEngine::skuLookupKeys($sku) as $key) {
                    $map[$key] ??= $shopSku !== '' ? $shopSku : $sku;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array{offers: list<array<string, mixed>>}  $index
     * @return array<string, string>  digits-only UPC => shop_sku
     */
    public static function upcMap(array $index): array
    {
        $map = [];
        foreach (self::activeFirst($index) as $offer) {
            $upc = ltrim(preg_replace('/\D/', '', (string) ($offer['upc'] ?? '')) ?? '', '0');
            if ($upc !== '') {
                $map[$upc] ??= (string) ($offer['shop_sku'] ?? '');
            }
        }

        return $map;
    }
}
