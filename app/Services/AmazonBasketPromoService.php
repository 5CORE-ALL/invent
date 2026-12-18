<?php

namespace App\Services;

use App\Models\AmazonDatasheet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Read Amazon Buy X Get % off (BASKET_BUILDING) promotions for Amazon Analytics.
 * SP-API Promotions 2025-12-01 can search and retrieve these; it cannot create them.
 */
class AmazonBasketPromoService
{
    public const CACHE_KEY = 'amazon_basket_promos_v1';

    public const CACHE_TTL_SECONDS = 600;

    private const ENDPOINT = 'https://sellingpartnerapi-na.amazon.com';

    public function __construct(private AmazonSpApiService $spApi)
    {
    }

    /**
     * @return array{
     *   ok: bool,
     *   error: ?string,
     *   fetched_at: ?string,
     *   cached: bool,
     *   promotions: list<array<string, mixed>>,
     *   sku_map: array<string, array<string, mixed>>,
     *   asin_map: array<string, array<string, mixed>>,
     *   running_count: int,
     *   mapped_sku_count: int
     * }
     */
    public function snapshot(bool $refresh = false): array
    {
        if (! $refresh) {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && ($cached['ok'] ?? false)) {
                $cached['cached'] = true;

                return $cached;
            }
        }

        $fresh = $this->pullFromAmazon();
        if ($fresh['ok']) {
            Cache::put(self::CACHE_KEY, $fresh, self::CACHE_TTL_SECONDS);
        }

        return $fresh;
    }

    /**
     * Live check of one SKU: every Amazon promotion (any type or status) that includes it.
     * Uses searchPromotions with the skus filter, so it does not depend on the cached snapshot.
     *
     * @return array{ok: bool, error: ?string, sku: string, promotions: list<array<string, mixed>>, active: list<array<string, mixed>>, checked_at: string}
     */
    public function checkSku(string $sku): array
    {
        $sku = trim(str_replace("\xC2\xA0", ' ', $sku));
        $out = [
            'ok' => false,
            'error' => null,
            'sku' => $sku,
            'promotions' => [],
            'active' => [],
            'checked_at' => now()->toIso8601String(),
        ];
        if ($sku === '') {
            $out['error'] = 'Enter a SKU.';

            return $out;
        }
        if (! config('services.amazon_sp.refresh_token') || ! config('services.amazon_sp.client_id')) {
            $out['error'] = 'Amazon SP-API credentials are not set on this server.';

            return $out;
        }

        try {
            $marketplace = config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER';
            $rows = [];
            $token = null;
            $pages = 0;
            do {
                $query = [
                    'marketplaceIds' => $marketplace,
                    'skus' => $sku,
                    'limit' => 100,
                    'locale' => 'en_US',
                ];
                if (is_string($token) && $token !== '') {
                    $query['paginationToken'] = $token;
                }
                $body = $this->spGet('/promotions/2025-12-01/promotions', $query);
                foreach ((array) ($body['promotions'] ?? []) as $promo) {
                    if (is_array($promo)) {
                        $rows[] = self::summarizePromotion($promo);
                    }
                }
                $token = $body['pagination']['nextToken'] ?? $body['paginationToken'] ?? null;
                $pages++;
            } while (is_string($token) && $token !== '' && $pages < 5);
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();

            return $out;
        }

        $rank = ['RUNNING' => 0, 'UPCOMING' => 1, 'PROCESSING' => 2, 'EXPIRED' => 3, 'CANCELLED' => 4, 'FAILED' => 5];
        usort($rows, function (array $a, array $b) use ($rank): int {
            $ra = $rank[$a['status']] ?? 9;
            $rb = $rank[$b['status']] ?? 9;

            return $ra !== $rb ? $ra <=> $rb : strcmp((string) $b['start'], (string) $a['start']);
        });

        $out['ok'] = true;
        $out['promotions'] = $rows;
        $out['active'] = array_values(array_filter(
            $rows,
            fn (array $p): bool => in_array($p['status'], ['RUNNING', 'UPCOMING'], true)
        ));

        return $out;
    }

    /**
     * Load SKUs for one promotion and merge them into the cached snapshot.
     *
     * @return array{ok: bool, error: ?string, promotion_id: string, skus: list<string>, asins: list<string>, snapshot: array<string, mixed>}
     */
    public function loadPromotionSkus(string $promotionId): array
    {
        $promotionId = trim($promotionId);
        $snap = $this->snapshot(false);
        if (! ($snap['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => $snap['error'] ?? 'Could not load Amazon promotions.',
                'promotion_id' => $promotionId,
                'skus' => [],
                'asins' => [],
                'snapshot' => $snap,
            ];
        }

        $promo = null;
        foreach ($snap['promotions'] as $row) {
            if (($row['promotion_id'] ?? '') === $promotionId) {
                $promo = $row;
                break;
            }
        }
        if ($promo === null) {
            return [
                'ok' => false,
                'error' => 'Promotion not found.',
                'promotion_id' => $promotionId,
                'skus' => [],
                'asins' => [],
                'snapshot' => $snap,
            ];
        }

        try {
            $items = $this->fetchSelectionItems($promo);
        } catch (\Throwable $e) {
            Log::warning('Amazon basket promo SKU load failed', [
                'promotion_id' => $promotionId,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'promotion_id' => $promotionId,
                'skus' => [],
                'asins' => [],
                'snapshot' => $snap,
            ];
        }

        $snap = $this->mergeItemsIntoSnapshot($snap, $promo, $items);
        Cache::put(self::CACHE_KEY, $snap, self::CACHE_TTL_SECONDS);

        return [
            'ok' => true,
            'error' => null,
            'promotion_id' => $promotionId,
            'skus' => $items['skus'],
            'asins' => $items['asins'],
            'snapshot' => $snap,
        ];
    }

    /**
     * @param  array<string, mixed>  $promo
     * @return array<string, mixed>
     */
    public static function summarizePromotion(array $promo): array
    {
        $qty = self::quantityFromCondition($promo['purchaseRequirements']['condition'] ?? null);
        $discount = self::discountLabel($promo['benefit']['discount'] ?? null);
        $tiers = [];
        if ($qty !== null || $discount !== '') {
            $tiers[] = [
                'buy' => $qty,
                'discount' => $discount,
                'percent_off' => self::percentOff($promo['benefit']['discount'] ?? null),
                'amount_off' => self::amountOff($promo['benefit']['discount'] ?? null),
            ];
        }
        foreach ((array) ($promo['benefit']['additionalTiers'] ?? []) as $tier) {
            if (! is_array($tier)) {
                continue;
            }
            $tierQty = self::quantityFromCondition($tier['purchaseCondition'] ?? null);
            $tierDiscount = is_array($tier['discount'] ?? null) ? $tier['discount'] : null;
            $tiers[] = [
                'buy' => $tierQty,
                'discount' => self::discountLabel($tierDiscount),
                'percent_off' => self::percentOff($tierDiscount),
                'amount_off' => self::amountOff($tierDiscount),
            ];
        }

        $selection = is_array($promo['selection'] ?? null) ? $promo['selection'] : [];
        $buySelection = is_array($promo['purchaseRequirements']['selection'] ?? null)
            ? $promo['purchaseRequirements']['selection']
            : $selection;

        return [
            'promotion_id' => (string) ($promo['promotionId'] ?? ''),
            'title' => (string) ($promo['promotionTitle'] ?? ''),
            'status' => strtoupper((string) ($promo['status'] ?? '')),
            'type' => strtoupper((string) ($promo['promotionType'] ?? '')),
            'start' => (string) ($promo['schedule']['startDate'] ?? ''),
            'end' => (string) ($promo['schedule']['endDate'] ?? ''),
            'buy_qty' => $qty,
            'discount' => $discount,
            'percent_off' => self::percentOff($promo['benefit']['discount'] ?? null),
            'tiers' => $tiers,
            'tiers_label' => self::tiersLabel($tiers),
            'selection_id' => (string) ($selection['selectionId'] ?? $buySelection['selectionId'] ?? ''),
            'selection_revision' => (int) ($selection['revisionId'] ?? $buySelection['revisionId'] ?? 1),
            'selection_type' => strtoupper((string) ($selection['type'] ?? $buySelection['type'] ?? '')),
            'sku_count' => 0,
            'skus_loaded' => false,
        ];
    }

    /**
     * @param  list<array{buy: ?int, discount: string}>  $tiers
     */
    public static function tiersLabel(array $tiers): string
    {
        $parts = [];
        foreach ($tiers as $tier) {
            $buy = $tier['buy'] ?? null;
            $discount = trim((string) ($tier['discount'] ?? ''));
            if ($buy === null && $discount === '') {
                continue;
            }
            $parts[] = ($buy !== null ? 'Buy '.$buy : 'Buy').($discount !== '' ? ' get '.$discount : '');
        }

        return implode(' · ', $parts);
    }

    public static function skuKey(?string $sku): string
    {
        return AmazonDatasheet::normalizeSkuForLookup($sku);
    }

    /**
     * @return array{
     *   ok: bool,
     *   error: ?string,
     *   fetched_at: ?string,
     *   cached: bool,
     *   promotions: list<array<string, mixed>>,
     *   sku_map: array<string, array<string, mixed>>,
     *   asin_map: array<string, array<string, mixed>>,
     *   running_count: int,
     *   mapped_sku_count: int
     * }
     */
    private function pullFromAmazon(): array
    {
        $empty = [
            'ok' => false,
            'error' => null,
            'fetched_at' => null,
            'cached' => false,
            'promotions' => [],
            'sku_map' => [],
            'asin_map' => [],
            'running_count' => 0,
            'mapped_sku_count' => 0,
        ];

        if (! config('services.amazon_sp.refresh_token') || ! config('services.amazon_sp.client_id')) {
            $empty['error'] = 'Amazon SP-API credentials are not set on this server.';

            return $empty;
        }

        try {
            $raw = $this->searchBasketPromotions();
        } catch (\Throwable $e) {
            $empty['error'] = $e->getMessage();

            return $empty;
        }

        $promotions = [];
        foreach ($raw as $promo) {
            if (! is_array($promo)) {
                continue;
            }
            $summary = self::summarizePromotion($promo);
            if ($summary['promotion_id'] === '') {
                continue;
            }
            $promotions[] = $summary;
        }

        usort($promotions, function (array $a, array $b): int {
            $rank = ['RUNNING' => 0, 'UPCOMING' => 1, 'PROCESSING' => 2, 'EXPIRED' => 3, 'CANCELLED' => 4, 'FAILED' => 5];
            $ra = $rank[$a['status']] ?? 9;
            $rb = $rank[$b['status']] ?? 9;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return strcmp((string) $b['start'], (string) $a['start']);
        });

        $snap = [
            'ok' => true,
            'error' => null,
            'fetched_at' => now()->toIso8601String(),
            'cached' => false,
            'promotions' => $promotions,
            'sku_map' => [],
            'asin_map' => [],
            'running_count' => count(array_filter($promotions, fn ($p) => in_array($p['status'], ['RUNNING', 'UPCOMING'], true))),
            'mapped_sku_count' => 0,
        ];

        foreach ($snap['promotions'] as $promo) {
            if (! in_array($promo['status'], ['RUNNING', 'UPCOMING'], true)) {
                continue;
            }
            try {
                $items = $this->fetchSelectionItems($promo);
                $snap = $this->mergeItemsIntoSnapshot($snap, $promo, $items);
            } catch (\Throwable $e) {
                Log::warning('Amazon basket promo selection skipped', [
                    'promotion_id' => $promo['promotion_id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $snap;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchBasketPromotions(): array
    {
        $marketplace = config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER';
        $out = [];
        $token = null;
        $pages = 0;
        do {
            $query = [
                'marketplaceIds' => $marketplace,
                'promotionTypes' => 'BASKET_BUILDING',
                'limit' => 100,
                'locale' => 'en_US',
            ];
            if (is_string($token) && $token !== '') {
                $query['paginationToken'] = $token;
            }
            $body = $this->spGet('/promotions/2025-12-01/promotions', $query);
            foreach ((array) ($body['promotions'] ?? []) as $promo) {
                if (is_array($promo)) {
                    $out[] = $promo;
                }
            }
            $token = $body['pagination']['nextToken'] ?? $body['paginationToken'] ?? null;
            $pages++;
        } while (is_string($token) && $token !== '' && $pages < 10);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $promo
     * @return array{skus: list<string>, asins: list<string>}
     */
    private function fetchSelectionItems(array $promo): array
    {
        $skus = [];
        $asins = [];
        $selectionType = strtoupper((string) ($promo['selection_type'] ?? ''));
        if ($selectionType === 'CATALOG') {
            return ['skus' => [], 'asins' => []];
        }

        $promotionId = (string) ($promo['promotion_id'] ?? '');
        $selectionId = (string) ($promo['selection_id'] ?? '');
        $revisionId = (int) ($promo['selection_revision'] ?? 1);
        if ($promotionId === '' || $selectionId === '') {
            $detail = $this->spGet('/promotions/2025-12-01/promotions/'.rawurlencode($promotionId), [
                'includedData' => 'SELECTION',
                'locale' => 'en_US',
            ]);
            $selectionId = (string) ($detail['selection']['selectionId'] ?? $detail['purchaseRequirements']['selection']['selectionId'] ?? '');
            $revisionId = (int) ($detail['selection']['revisionId'] ?? $detail['purchaseRequirements']['selection']['revisionId'] ?? 1);
            $selectionType = strtoupper((string) ($detail['selection']['type'] ?? ''));
            foreach ((array) ($detail['selection']['selectionDetails']['items'] ?? []) as $item) {
                $this->collectItem($item, $skus, $asins);
            }
            if ($selectionType === 'CATALOG') {
                return ['skus' => array_values($skus), 'asins' => array_values($asins)];
            }
        }

        if ($selectionId === '') {
            return ['skus' => array_values($skus), 'asins' => array_values($asins)];
        }

        $token = null;
        $pages = 0;
        do {
            $query = [
                'revisionId' => max(1, $revisionId),
                'limit' => 100,
                'locale' => 'en_US',
            ];
            if (is_string($token) && $token !== '') {
                $query['paginationToken'] = $token;
            }
            $body = $this->spGet(
                '/promotions/2025-12-01/promotions/'.rawurlencode($promotionId).'/selections/'.rawurlencode($selectionId),
                $query
            );
            foreach ((array) ($body['selection']['selectionDetails']['items'] ?? $body['items'] ?? []) as $item) {
                $this->collectItem($item, $skus, $asins);
            }
            $token = $body['selection']['selectionDetails']['pagination']['nextToken']
                ?? $body['pagination']['nextToken']
                ?? $body['paginationToken']
                ?? null;
            $pages++;
        } while (is_string($token) && $token !== '' && $pages < 30);

        return ['skus' => array_values($skus), 'asins' => array_values($asins)];
    }

    /**
     * @param  array<string, true>  $skus
     * @param  array<string, true>  $asins
     */
    private function collectItem(mixed $item, array &$skus, array &$asins): void
    {
        if (! is_array($item)) {
            return;
        }
        $sku = self::skuKey(isset($item['sku']) ? (string) $item['sku'] : '');
        $asin = strtoupper(trim((string) ($item['asin'] ?? '')));
        if ($sku !== '') {
            $skus[$sku] = true;
        }
        if ($asin !== '') {
            $asins[$asin] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $snap
     * @param  array<string, mixed>  $promo
     * @param  array{skus: list<string>, asins: list<string>}  $items
     * @return array<string, mixed>
     */
    private function mergeItemsIntoSnapshot(array $snap, array $promo, array $items): array
    {
        $label = (string) ($promo['tiers_label'] ?: $promo['discount'] ?: $promo['title']);
        $payload = [
            'promotion_id' => $promo['promotion_id'],
            'title' => $promo['title'],
            'status' => $promo['status'],
            'tiers_label' => $label,
            'buy_qty' => $promo['buy_qty'],
            'percent_off' => $promo['percent_off'],
            'discount' => $promo['discount'],
        ];
        foreach ($items['skus'] as $sku) {
            $snap['sku_map'][$sku] = $payload;
        }
        foreach ($items['asins'] as $asin) {
            $snap['asin_map'][$asin] = $payload;
        }
        foreach ($snap['promotions'] as $i => $row) {
            if (($row['promotion_id'] ?? '') === ($promo['promotion_id'] ?? '')) {
                $snap['promotions'][$i]['sku_count'] = count($items['skus']) ?: count($items['asins']);
                $snap['promotions'][$i]['skus_loaded'] = true;
            }
        }
        $snap['mapped_sku_count'] = count($snap['sku_map']);
        $snap['cached'] = false;

        return $snap;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function spGet(string $path, array $query = []): array
    {
        $accessToken = $this->spApi->getAccessToken();
        if (! $accessToken) {
            throw new \RuntimeException('Unable to obtain Amazon SP-API access token.');
        }

        $url = self::ENDPOINT.$path;
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        $response = Http::withoutVerifying()
            ->timeout(45)
            ->connectTimeout(20)
            ->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Accept' => 'application/json',
            ])
            ->get($url);

        $body = $response->json();
        $body = is_array($body) ? $body : [];
        if ($response->failed()) {
            $msg = trim((string) ($body['errors'][0]['message'] ?? '')) ?: 'HTTP '.$response->status();
            throw new \RuntimeException('Amazon promotions API: '.$msg);
        }

        return $body;
    }

    private static function quantityFromCondition(mixed $condition): ?int
    {
        if (! is_array($condition)) {
            return null;
        }
        $qty = $condition['quantityThreshold']['quantity'] ?? null;

        return is_numeric($qty) ? (int) $qty : null;
    }

    /**
     * @param  array<string, mixed>|null  $discount
     */
    private static function discountLabel(?array $discount): string
    {
        if ($discount === null) {
            return '';
        }
        $pct = self::percentOff($discount);
        if ($pct !== null) {
            return rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.').'% off';
        }
        $amount = self::amountOff($discount);
        if ($amount !== null) {
            $currency = strtoupper((string) ($discount['currencyCode'] ?? 'USD'));

            return ($currency === 'USD' ? '$' : $currency.' ').rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.').' off';
        }

        return '';
    }

    /**
     * @param  array<string, mixed>|null  $discount
     */
    private static function percentOff(?array $discount): ?float
    {
        if ($discount === null || ! is_numeric($discount['percentOff'] ?? null)) {
            return null;
        }

        return (float) $discount['percentOff'];
    }

    /**
     * @param  array<string, mixed>|null  $discount
     */
    private static function amountOff(?array $discount): ?float
    {
        if ($discount === null || ! is_numeric($discount['amountOff'] ?? null)) {
            return null;
        }

        return (float) $discount['amountOff'];
    }
}
