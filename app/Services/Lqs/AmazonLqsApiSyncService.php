<?php

namespace App\Services\Lqs;

use App\Models\AmazonDatasheet;
use App\Models\LqsMarketplaceScore;
use App\Models\ProductMaster;
use App\Services\AmazonSpApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls the live Amazon listing (Listings Items API) and stores an API-based LQS (0-100) in
 * lqs_marketplace_scores (marketplace = 'amz'). Same pattern as the eBay / Temu / Shein LQS services.
 *
 * LQS Amz shows this score on the 0-10 scale (score / 10). Jungle Scout stays as a fallback for SKUs
 * that have not been scored from the API yet.
 *
 * @see AmazonListingQualityScorer
 */
class AmazonLqsApiSyncService
{
    public const MARKETPLACE = 'amz';

    public const LOCK_KEY = 'lqs-sync-amz-lock';

    public const STATUS_KEY = 'lqs-sync-amz-status';

    public function __construct(
        private readonly AmazonSpApiService $api,
        private readonly AmazonListingQualityScorer $scorer,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->api->isConfigured()
            && Schema::hasTable('lqs_marketplace_scores')
            && Schema::hasTable('amazon_datsheets');
    }

    public static function normalizeSku(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    /**
     * Product Master SKUs that have an Amazon ASIN, with the Amazon seller SKU to query.
     * Uses the same SKU/ASIN matching as the LQS Amz table.
     *
     * @param  list<string>|null  $only
     * @return array<string, array{sku: string, seller_sku: string, asin: string, price: float}> keyed by normalized SKU
     */
    public function targets(?array $only = null): array
    {
        $wanted = $only === null ? null : array_flip(array_map([self::class, 'normalizeSku'], $only));

        $amazonAll = AmazonDatasheet::all();
        $byExact = $amazonAll->keyBy(fn ($row) => self::normalizeSku((string) $row->sku));
        $byGrouped = $amazonAll->groupBy(fn ($row) => AmazonDatasheet::normalizeSkuForLookup($row->sku ?? ''));

        $out = [];
        foreach (ProductMaster::query()
            ->select(['id', 'sku'])
            ->whereNotNull('sku')->where('sku', '!=', '')
            ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
            ->get() as $pm) {
            $pmSku = trim((string) $pm->sku);
            $key = self::normalizeSku($pmSku);
            if (isset($out[$key]) || ($wanted !== null && ! isset($wanted[$key]))) {
                continue;
            }
            $row = AmazonDatasheet::pickBestForProductSku($pmSku, $byGrouped->get(AmazonDatasheet::normalizeSkuForLookup($pmSku)))
                ?? $byExact->get($key);
            $asin = $row ? strtoupper(trim((string) ($row->asin ?? ''))) : '';
            $sellerSku = $row ? trim((string) ($row->sku ?? '')) : '';
            if ($row === null || $asin === '' || $sellerSku === '') {
                continue;
            }
            $out[$key] = [
                'sku' => $pmSku,
                'seller_sku' => $sellerSku,
                'asin' => $asin,
                'price' => (float) ($row->price ?? 0),
            ];
        }

        return $out;
    }

    /** SKUs with an ASIN (the page's "of N" denominator). */
    public function catalogSkus(): array
    {
        return Cache::remember('lqs-amz-catalog-skus', 60, fn () => array_keys($this->targets()));
    }

    /**
     * Fetch + score one listing without saving.
     *
     * @param  array{sku: string, seller_sku: string, asin: string, price: float}  $target
     * @return array{score: float, facts: array<string, mixed>, checks: list<array<string, mixed>>, findings: string, suggestions: string}
     */
    public function assess(array $target): array
    {
        $res = $this->api->getListingForQuality($target['seller_sku']);
        if (! $res['success']) {
            $why = trim((string) $res['message']);
            throw new \RuntimeException('Amazon Listings API failed for '.$target['seller_sku'].($res['status'] ? ' (HTTP '.$res['status'].')' : '').($why !== '' ? ': '.$why : '.'));
        }

        return $this->scorer->score($res['listing'] + ['price' => $target['price']]);
    }

    /**
     * @param  array{sku: string, seller_sku: string, asin: string, price: float}  $target
     * @return array{sku: string, lqs: float, findings: string, suggestions: string, checks: list<array<string, mixed>>}
     */
    public function saveListing(array $target, ?array $result = null): array
    {
        $result ??= $this->assess($target);
        $key = self::normalizeSku($target['sku']);

        $row = ['lqs' => $result['score'], 'listing_id' => $target['asin']];
        if ($target['price'] > 0) {
            $row['price'] = $target['price'];
        }
        if (Schema::hasColumn('lqs_marketplace_scores', 'audit_findings')) {
            $row['audit_findings'] = $result['findings'];
            $row['audit_suggestions'] = $result['suggestions'];
        }
        LqsMarketplaceScore::updateOrCreate(['marketplace' => self::MARKETPLACE, 'sku' => $key], $row);

        return [
            'sku' => $key,
            'lqs' => $result['score'],
            'findings' => $result['findings'],
            'suggestions' => $result['suggestions'],
            'checks' => $result['checks'],
        ];
    }

    /** @return array{sku: string, lqs: float, findings: string, suggestions: string, checks: list<array<string, mixed>>} */
    public function syncSku(string $sku): array
    {
        $target = $this->targets([$sku])[self::normalizeSku($sku)] ?? null;
        if ($target === null) {
            throw new \RuntimeException('SKU '.$sku.' has no Amazon ASIN in the Amazon datasheet.');
        }

        return $this->saveListing($target);
    }
}
