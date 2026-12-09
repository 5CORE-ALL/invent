<?php

namespace App\Services\MarketplaceManager;

use App\Models\ShopifySku;
use App\Services\Temu2ApiService;
use App\Services\Temu3ApiService;
use App\Services\TemuApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The SKUs a marketplace itself lists as Inactive (and, for Amazon, the listings it flags with a policy /
 * compliance error), read straight from the marketplace API once a day and stored.
 *
 *  - Temu 1 / 2 / 3: the "Inactive" section of Seller Center (SKU list + goods list, search type INACTIVE).
 *  - Amazon: Listings Items search with ERROR severity issues (the listings that show up in Account Health).
 *
 * /inactive-listings uses this instead of the locally derived statuses when a snapshot exists.
 */
class MarketplaceInactiveSnapshot
{
    private const KEY = 'mm.inactive_snapshot.v1.';

    /** @var array<string, array<string, mixed>|null> */
    private static array $memo = [];

    public static function forget(): void
    {
        self::$memo = [];
    }

    /**
     * @return array{fetched_at: string, skus: list<string>, reasons: array<string, string>}|null
     */
    public static function get(string $mm): ?array
    {
        $mm = strtolower(trim($mm));
        if (array_key_exists($mm, self::$memo)) {
            return self::$memo[$mm];
        }
        try {
            $data = Cache::get(self::KEY.$mm);
        } catch (\Throwable $e) {
            $data = null;
        }

        return self::$memo[$mm] = (is_array($data) && isset($data['skus']) && is_array($data['skus'])) ? $data : null;
    }

    /**
     * @return list<string>|null null when no snapshot has been taken yet
     */
    public static function skus(string $mm): ?array
    {
        $snap = self::get($mm);

        return $snap === null ? null : array_values($snap['skus']);
    }

    /** Upper-case keys (plain + Shopify-normalised) of the snapshot SKUs. @return array<string, true> */
    public static function keys(string $mm): array
    {
        $out = [];
        foreach ((self::get($mm)['skus'] ?? []) as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $out[strtoupper($sku)] = true;
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: '');
            if ($norm !== '') {
                $out[$norm] = true;
            }
            $compact = strtoupper(ShopifySku::compactSkuForLookup($sku) ?: '');
            if ($compact !== '') {
                $out[$compact] = true;
            }
        }

        return $out;
    }

    public static function reasonFor(string $mm, string $sku): ?string
    {
        $reasons = self::get($mm)['reasons'] ?? [];
        $sku = trim($sku);
        if ($sku === '' || $reasons === []) {
            return null;
        }

        return $reasons[strtoupper($sku)] ?? null;
    }

    /**
     * @param  list<string>  $skus
     * @param  array<string, string>  $reasons  UPPER sku => reason
     */
    private static function store(string $mm, array $skus, array $reasons): void
    {
        $skus = array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $skus), static fn ($s) => $s !== '')));
        Cache::forever(self::KEY.$mm, [
            'fetched_at' => now()->toIso8601String(),
            'skus' => $skus,
            'reasons' => $reasons,
        ]);
        self::forget();
    }

    /**
     * Temu: every SKU in the Inactive section (SKU list + goods list).
     *
     * @return array{ok: bool, count?: int, error?: string}
     */
    public function refreshTemu(string $mm): array
    {
        $api = match ($mm) {
            'temu' => app(TemuApiService::class),
            'temu2' => app(Temu2ApiService::class),
            'temu3' => app(Temu3ApiService::class),
            default => null,
        };
        if ($api === null || ! $api->isConfigured()) {
            return ['ok' => false, 'error' => 'Temu API not configured for '.$mm];
        }

        $skus = [];
        $reasons = [];

        // 1) SKU list, search type INACTIVE.
        $skuRows = $this->temuPages($api, 'temu.local.sku.list.retrieve', ['skuSearchType' => 'INACTIVE'], 'skuList');
        if ($skuRows === null) {
            return ['ok' => false, 'error' => 'Temu SKU list (Inactive) could not be read for '.$mm];
        }
        foreach ($skuRows as $row) {
            $sn = trim((string) ($row['outSkuSn'] ?? $row['skuSn'] ?? ''));
            if ($sn !== '') {
                $skus[] = $sn;
            }
        }

        // 2) Goods list, search type INACTIVE (every SKU of an inactive product). A failure here keeps step 1.
        $goodsRows = $this->temuPages($api, 'temu.local.goods.list.retrieve', ['goodsSearchType' => 'INACTIVE'], 'goodsList');
        foreach ($goodsRows ?? [] as $goods) {
            $reason = '';
            foreach (['statusDesc', 'subStatus', 'goodsSubStatus', 'statusName'] as $f) {
                if (! empty($goods[$f]) && is_scalar($goods[$f])) {
                    $reason = trim((string) $goods[$f]);
                    break;
                }
            }
            foreach ((array) ($goods['skuInfoList'] ?? []) as $info) {
                $sn = trim((string) ($info['skuSn'] ?? $info['outSkuSn'] ?? ''));
                if ($sn === '') {
                    continue;
                }
                $skus[] = $sn;
                if ($reason !== '') {
                    $reasons[strtoupper($sn)] = $reason;
                }
            }
        }

        if ($skus === [] && Cache::has(self::KEY.$mm)) {
            // An empty answer must not wipe a good snapshot; keep the old one.
            return ['ok' => false, 'error' => 'Temu returned no inactive SKUs for '.$mm.' - kept the previous snapshot'];
        }

        self::store($mm, $skus, $reasons);

        return ['ok' => true, 'count' => count(self::get($mm)['skus'] ?? [])];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>|null null when Temu refused a call or the list is incomplete
     */
    private function temuPages(TemuApiService $api, string $type, array $params, string $listKey): ?array
    {
        $found = [];
        $pageToken = null;
        $pages = 0;
        do {
            $body = $params + ['pageSize' => 100];
            if ($pageToken) {
                $body['pageToken'] = $pageToken;
            }
            $res = $api->callOpenApi($type, $body, 45);
            if (! ($res['success'] ?? false)) {
                Log::info('MarketplaceInactiveSnapshot: Temu call failed', ['type' => $type, 'error' => $res['errorMsg'] ?? $res['message'] ?? '']);

                return null;
            }
            foreach ((array) ($res['result'][$listKey] ?? []) as $row) {
                if (is_array($row)) {
                    $found[] = $row;
                }
            }
            $pageToken = $res['result']['pagination']['nextToken'] ?? null;
            $pages++;
            usleep(200000);
        } while ($pageToken && $pages < 300);

        return $pageToken ? null : $found;
    }

    /**
     * Amazon: listings with an ERROR severity issue (policy / compliance / safety, missing required data...).
     *
     * @return array{ok: bool, count?: int, error?: string}
     */
    public function refreshAmazonCompliance(): array
    {
        $res = app(\App\Services\AmazonSpApiService::class)->listingsWithErrors();
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Amazon listing issues could not be read')];
        }

        $skus = [];
        $reasons = [];
        foreach ((array) ($res['items'] ?? []) as $sku => $reason) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $skus[] = $sku;
            $reasons[strtoupper($sku)] = (string) $reason;
        }
        self::store('amazon', $skus, $reasons);

        return ['ok' => true, 'count' => count($skus)];
    }
}
