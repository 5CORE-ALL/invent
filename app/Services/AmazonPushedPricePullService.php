<?php

namespace App\Services;

use App\Models\AmazonBuyboxData;
use App\Models\AmazonDatasheet;
use App\Models\AmazonDataView;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * An accepted update is not proof of a live offer. Only Amazon observations
 * may change Price; retries check whether the submitted S PRC has gone live.
 */
class AmazonPushedPricePullService
{
    public const DELAY_MINUTES = 2;

    public const MAX_ATTEMPTS = 6;

    public function scheduleAfterPush(string $gridSku, ?string $sellerSku = null, ?float $expected = null): void
    {
        $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', $gridSku)));
        if ($sku === '') {
            return;
        }

        $row = AmazonDataView::firstOrNew(['sku' => $sku]);
        $value = is_array($row->value)
            ? $row->value
            : (json_decode($row->value ?? '{}', true) ?? []);

        $value['PRICE_PULL_STATUS'] = 'pending';
        $value['PRICE_PULL_DUE_AT'] = now()->addMinutes(self::DELAY_MINUTES)->toDateTimeString();
        $value['PRICE_PULL_ATTEMPTS'] = 0;
        $value['PRICE_PULL_EXPECTED'] = $expected;
        $seller = trim((string) $sellerSku);
        if ($seller !== '') {
            $value['PRICE_PULL_SELLER_SKU'] = $seller;
        }
        // Preserve the last actual observation during propagation, never a legacy
        // "pulled" value that may have been synthesized from the submitted sale.
        if (($value['PRICE_PULL_SOURCE'] ?? null) !== 'b2c_offer') {
            unset($value['PRICE_PULLED_AT'], $value['PRICE_PULLED_VALUE']);
        }

        $row->value = $value;
        $row->save();
    }

    /**
     * @return array{price: ?float, from_live: bool, wrote: bool}
     */
    public function confirmAfterPush(string $gridSku, ?string $sellerSku, float $listingPrice): array
    {
        $listingPrice = round($listingPrice, 2);
        $out = ['price' => null, 'from_live' => false, 'wrote' => false];
        if ($listingPrice < 0.01) {
            return $out;
        }

        $seller = trim((string) $sellerSku);
        $this->scheduleAfterPush($gridSku, $seller, $listingPrice);

        try {
            $apiSku = $seller !== ''
                ? $seller
                : (string) (AmazonDatasheet::resolveSellerMskuByProductKey($gridSku) ?: $gridSku);
            $live = $this->currentListingPrice(app(AmazonSpApiService::class)->getListingsItemFullDetails($apiSku));
            if ($live !== null) {
                $out['price'] = $live;
                $out['from_live'] = true;
                $out['wrote'] = $this->writeDatasheetPrice($gridSku, $apiSku, $live);
                if ($out['wrote']) {
                    $this->markPulled($gridSku, $apiSku, $live);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon immediate price pull after push failed', [
                'sku' => $gridSku,
                'seller_sku' => $seller,
                'error' => $e->getMessage(),
            ]);
        }

        return $out;
    }

    /**
     * Last Dil / Push Prc Sale from amazon_data_view.value.
     *
     * @param  array<string, mixed>  $dv
     */
    public static function pushedSaleFromValue(array $dv): ?float
    {
        $sale = AmazonSpApiService::lastPushedSaleBusinessMin($dv)['sale'] ?? null;

        return ($sale !== null && $sale > 0) ? round((float) $sale, 2) : null;
    }

    /**
     * Price Amazon.com shows. An active Sales Price is the customer price.
     * Your Price is only used when there is no sale.
     */
    public static function customerPrice(?float $yourPrice, ?float $salePrice): ?float
    {
        $sale = ($salePrice !== null && $salePrice > 0) ? round($salePrice, 2) : 0.0;
        $your = ($yourPrice !== null && $yourPrice > 0) ? round($yourPrice, 2) : 0.0;
        if ($sale > 0) {
            return $sale;
        }
        if ($your > 0) {
            return $your;
        }

        return null;
    }

    /**
     * Older versions sometimes stamped the submitted sale as "pulled" after
     * failed GETs. Only trust timestamped B2C observations newer than Buy Box.
     */
    public static function tabulatorPrice(?float $sheetOrSite, ?string $siteFetchedAt, array $value): float
    {
        $pulled = (float) ($value['PRICE_PULLED_VALUE'] ?? 0);
        $at = strtotime((string) ($value['PRICE_PULLED_AT'] ?? ''));
        if (($value['PRICE_PULL_SOURCE'] ?? null) === 'b2c_offer' && $pulled > 0 && $at
            && $at >= now()->subHours(AmazonBuyboxData::SITE_PRICE_MAX_AGE_HOURS)->timestamp
            && $at > (int) strtotime((string) $siteFetchedAt)) {
            return round($pulled, 2);
        }

        return round((float) $sheetOrSite, 2);
    }

    /**
     * Price the Amazon Analytics grid shows: Buy Box overlay, then a newer B2C pull.
     *
     * @param  array{price?: float, fetched_at?: string|null}|null  $sitePrice
     * @param  array<string, mixed>  $value
     */
    public static function displayedPrice(?float $sheetPrice, ?array $sitePrice, array $value): float
    {
        $price = (float) $sheetPrice;
        $fetched = null;
        if (is_array($sitePrice) && (float) ($sitePrice['price'] ?? 0) > 0) {
            $price = (float) $sitePrice['price'];
            $fetched = isset($sitePrice['fetched_at']) ? (string) $sitePrice['fetched_at'] : null;
        }

        return self::tabulatorPrice($price, $fetched, $value);
    }

    /**
     * Fresh Buy Box customer prices keyed by uppercase / compact SKU.
     *
     * @return array<string, array{price: float, fetched_at: string}>
     */
    public static function freshSitePriceMap(): array
    {
        if (! Schema::hasTable('amazon_buybox_data')) {
            return [];
        }

        $map = [];
        foreach (AmazonBuyboxData::applyFreshSitePrice(AmazonBuyboxData::query())
            ->get(['sku', 'our_listing_price', 'fetched_at']) as $row) {
            $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $row->sku)));
            if ($sku === '') {
                continue;
            }
            $price = [
                'price' => round((float) $row->our_listing_price, 2),
                'fetched_at' => (string) $row->fetched_at,
            ];
            $map[$sku] = $price;
            $compact = AmazonDatasheet::normalizeSkuForLookup($sku);
            if ($compact !== '') {
                $map[$compact] = $price;
            }
        }

        return $map;
    }

    /**
     * Merchant listings "price" is Amazon's current price for that SKU.
     * Keep it when it disagrees with the S PRC we pushed.
     */
    public static function listingsReportPriceToWrite(?float $reportPrice): ?float
    {
        return ($reportPrice !== null && $reportPrice > 0) ? round($reportPrice, 2) : null;
    }

    /**
     * The merchant listings report "price" is Your Price (base). When a pushed Sale is running below it,
     * Amazon.com shows the Sale, so writing the report price would put the wrong (higher) price on the
     * grid every night. Returns null = leave the stored price alone (Buy Box / pull keep it current).
     */
    public static function listingsReportPriceForSheet(?float $reportPrice, ?float $pushedSale): ?float
    {
        $price = self::listingsReportPriceToWrite($reportPrice);
        if ($price === null) {
            return null;
        }
        if ($pushedSale !== null && $pushedSale > 0 && $price > round($pushedSale, 2) + 0.004) {
            return null;
        }

        return $price;
    }

    /**
     * Persist the live Amazon customer price, including when it is not the S PRC.
     */
    public static function livePriceToPersist(?float $live, ?float $expectedPushed): ?float
    {
        if ($live === null || $live < 0.01) {
            return null;
        }

        return round($live, 2);
    }

    /**
     * @return array<string, float> SKU keys (upper, spaced, compact) → pushed Sale
     */
    public function pushedSaleLookup(): array
    {
        $map = [];
        AmazonDataView::query()
            ->where(function ($q) {
                $q->where('value', 'like', '%AMAZON_PUSHED_SALE%')
                    ->orWhere('value', 'like', '%SPRICE_PUSHED_VALUE%');
            })
            ->get(['sku', 'value'])
            ->each(function (AmazonDataView $row) use (&$map) {
                $dv = is_array($row->value)
                    ? $row->value
                    : (json_decode((string) $row->value, true) ?: []);
                $sale = self::pushedSaleFromValue(is_array($dv) ? $dv : []);
                if ($sale === null) {
                    return;
                }
                $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $row->sku)));
                if ($sku === '') {
                    return;
                }
                $map[$sku] = $sale;
                $spaced = AmazonDatasheet::normalizeSkuSpaces($sku);
                if ($spaced !== '') {
                    $map[$spaced] = $sale;
                }
                $compact = AmazonDatasheet::normalizeSkuForLookup($sku);
                if ($compact !== '') {
                    $map[$compact] = $sale;
                }
            });

        return $map;
    }

    /**
     * @param  array<string, float>  $lookup
     */
    public static function lookupPushedSale(array $lookup, string $sku): ?float
    {
        $raw = strtoupper(trim(str_replace("\xc2\xa0", ' ', $sku)));
        foreach ([$raw, AmazonDatasheet::normalizeSkuSpaces($raw), AmazonDatasheet::normalizeSkuForLookup($raw)] as $key) {
            if ($key !== '' && isset($lookup[$key]) && $lookup[$key] > 0) {
                return round((float) $lookup[$key], 2);
            }
        }

        return null;
    }

    /**
     * Price stays the Amazon customer price. Do not rewrite it to S PRC.
     */
    public function repairPriceIfStale(string $gridSku, ?string $sellerSku, float $expected): bool
    {
        return false;
    }

    /**
     * Price stays the Amazon customer price. Do not rewrite it to S PRC.
     */
    public function restoreClobberedPushedSales(int $limit = 250): int
    {
        return 0;
    }

    /**
     * @return array{due: int, pulled: int, failed: int, retried: int, restored: int}
     */
    public function pullDue(int $limit = 30, int $delayMs = 500): array
    {
        $stats = [
            'due' => 0,
            'pulled' => 0,
            'failed' => 0,
            'retried' => 0,
            'restored' => 0,
        ];

        $due = $this->dueRows($limit);
        $stats['due'] = $due->count();
        if ($due->isEmpty()) {
            return $stats;
        }

        $api = app(AmazonSpApiService::class);

        foreach ($due as $row) {
            $gridSku = (string) $row->sku;
            $value = is_array($row->value)
                ? $row->value
                : (json_decode($row->value ?? '{}', true) ?? []);
            $sellerSku = $this->sellerSkuForPull($gridSku, $value);

            $details = $api->getListingsItemFullDetails($sellerSku);
            $price = $this->currentListingPrice($details);
            $row->refresh();
            if (($row->value['PRICE_PULL_STATUS'] ?? '') !== 'pending'
                || ($row->value['PRICE_PULL_DUE_AT'] ?? null) !== ($value['PRICE_PULL_DUE_AT'] ?? null)) {
                continue;
            }
            $value = $row->value;

            if ($price === null) {
                $attempts = ((int) ($value['PRICE_PULL_ATTEMPTS'] ?? 0)) + 1;
                $value['PRICE_PULL_ATTEMPTS'] = $attempts;
                if ($attempts >= self::MAX_ATTEMPTS) {
                    $value['PRICE_PULL_STATUS'] = 'failed';
                    $stats['failed']++;
                    Log::warning('Amazon pushed-price pull: no listing price after retries', [
                        'sku' => $gridSku,
                        'seller_sku' => $sellerSku,
                        'attempts' => $attempts,
                    ]);
                } else {
                    $value['PRICE_PULL_STATUS'] = 'pending';
                    $value['PRICE_PULL_DUE_AT'] = now()->addMinutes(self::DELAY_MINUTES)->toDateTimeString();
                    $stats['retried']++;
                }
                $row->value = $value;
                $row->save();
                $this->pause($delayMs);

                continue;
            }

            if (! $this->writeDatasheetPrice($gridSku, $sellerSku, $price)) {
                $value['PRICE_PULL_STATUS'] = 'failed';
                $value['PRICE_PULL_ATTEMPTS'] = ((int) ($value['PRICE_PULL_ATTEMPTS'] ?? 0)) + 1;
                $row->value = $value;
                $row->save();
                $stats['failed']++;
                $this->pause($delayMs);

                continue;
            }

            $value['PRICE_PULL_ATTEMPTS'] = (int) ($value['PRICE_PULL_ATTEMPTS'] ?? 0) + 1;
            $this->markPulled($gridSku, $sellerSku, $price, $row, $value);
            $stats[$row->value['PRICE_PULL_STATUS'] === 'pending' ? 'retried' : 'pulled']++;

            Log::info('Amazon pushed-price pull: Price column updated', [
                'sku' => $gridSku,
                'seller_sku' => $sellerSku,
                'price' => $price,
            ]);

            $this->pause($delayMs);
        }

        return $stats;
    }

    /**
     * Pull live listing Price now for specific grid SKUs (after a successful push).
     *
     * @param  list<string>  $skus
     * @return list<array{success:bool,sku:string,price:?float,message:string}>
     */
    public function pullSkusNow(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(static function ($s) {
            return strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $s)));
        }, $skus), static fn ($s) => $s !== '')));
        $skus = array_slice($skus, 0, 50);
        $out = [];
        if ($skus === []) {
            return $out;
        }

        $api = app(AmazonSpApiService::class);
        foreach ($skus as $gridSku) {
            $row = AmazonDataView::query()
                ->where(function ($q) use ($gridSku) {
                    $q->where('sku', $gridSku)
                        ->orWhereRaw("UPPER(TRIM(REPLACE(sku, ?, ' '))) = ?", ["\xc2\xa0", $gridSku]);
                })
                ->first();
            $value = $row
                ? (is_array($row->value) ? $row->value : (json_decode($row->value ?? '{}', true) ?? []))
                : [];
            if (! is_array($value)) {
                $value = [];
            }
            $sellerSku = $this->sellerSkuForPull($gridSku, $value);

            try {
                $details = $api->getListingsItemFullDetails($sellerSku);
                $price = $this->currentListingPrice($details);
                if ($price === null || ! $this->writeDatasheetPrice($gridSku, $sellerSku, $price)) {
                    $out[] = [
                        'success' => false,
                        'sku' => $gridSku,
                        'price' => null,
                        'message' => 'Live Amazon price not found',
                    ];
                    $this->pause(400);

                    continue;
                }

                $row?->refresh();
                $this->markPulled($gridSku, $sellerSku, $price, $row, $row?->value ?? []);

                $out[] = [
                    'success' => true,
                    'sku' => $gridSku,
                    'price' => $price,
                    'message' => 'Pulled live price $'.number_format($price, 2),
                ];
            } catch (\Throwable $e) {
                Log::warning('Amazon pushed-price pull-now failed', [
                    'sku' => $gridSku,
                    'error' => $e->getMessage(),
                ]);
                $out[] = [
                    'success' => false,
                    'sku' => $gridSku,
                    'price' => null,
                    'message' => $e->getMessage(),
                ];
            }

            $this->pause(400);
        }

        return $out;
    }

    /**
     * @return \Illuminate\Support\Collection<int, AmazonDataView>
     */
    private function dueRows(int $limit)
    {
        $now = now()->toDateTimeString();

        return AmazonDataView::query()
            ->where('value->PRICE_PULL_STATUS', 'pending')
            ->where('value->PRICE_PULL_DUE_AT', '<=', $now)
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function markPulled(string $gridSku, string $sellerSku, float $price, ?AmazonDataView $row = null, array $value = []): void
    {
        if ($row === null) {
            $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', $gridSku)));
            $row = AmazonDataView::firstOrNew(['sku' => $sku]);
            $value = is_array($row->value)
                ? $row->value
                : (json_decode($row->value ?? '{}', true) ?? []);
        }
        if (! is_array($value)) {
            $value = [];
        }

        $expected = $value['PRICE_PULL_EXPECTED'] ?? self::pushedSaleFromValue($value);
        $retry = ($value['PRICE_PULL_STATUS'] ?? '') === 'pending' && $expected > 0
            && ! AmazonSpApiService::listingPriceMatchesSprice($price, $expected)
            && (int) ($value['PRICE_PULL_ATTEMPTS'] ?? 0) < self::MAX_ATTEMPTS;
        $value['PRICE_PULL_STATUS'] = $retry ? 'pending' : 'pulled';
        if ($retry) {
            $value['PRICE_PULL_DUE_AT'] = now()->addMinutes(self::DELAY_MINUTES)->toDateTimeString();
        }
        $value['PRICE_PULL_SOURCE'] = 'b2c_offer';
        $value['PRICE_PULLED_AT'] = now()->toDateTimeString();
        $value['PRICE_PULLED_VALUE'] = $price;
        if ($sellerSku !== '') {
            $value['PRICE_PULL_SELLER_SKU'] = $sellerSku;
        }
        $row->value = $value;
        if (! $row->exists && $row->sku === null) {
            $row->sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', $gridSku)));
        }
        $row->save();
    }

    /**
     * Prefer the listings-report seller SKU. A stored PRICE_PULL_SELLER_SKU can
     * be the datasheet spelling Amazon rejects as invalid.
     *
     * @param  array<string, mixed>  $value
     */
    private function sellerSkuForPull(string $gridSku, array $value): string
    {
        $resolved = trim((string) (AmazonDatasheet::resolveSellerMskuByProductKey($gridSku) ?: ''));
        if ($resolved !== '') {
            return $resolved;
        }
        $stored = trim((string) ($value['PRICE_PULL_SELLER_SKU'] ?? ''));

        return $stored !== '' ? $stored : $gridSku;
    }

    private function currentListingPrice(array $details): ?float
    {
        // `customer_offer_price` (offers[]) is only Your Price; with a running Sale, Amazon.com
        // (and the Buy Box) show the Sale. Prefer that so Price matches the site.
        return self::livePriceToPersist($details['customer_price'] ?? $details['customer_offer_price'] ?? null, null);
    }

    private function writeDatasheetPrice(string $gridSku, string $sellerSku, float $price): bool
    {
        $normGrid = strtoupper(trim(str_replace("\xc2\xa0", ' ', $gridSku)));
        $normSeller = strtoupper(trim(str_replace("\xc2\xa0", ' ', $sellerSku)));
        $compact = AmazonDatasheet::normalizeSkuForLookup($gridSku);

        $candidates = AmazonDatasheet::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where(function ($q) use ($normGrid, $normSeller, $compact) {
                $q->whereRaw("UPPER(TRIM(REPLACE(sku, ?, ' '))) = ?", ["\xc2\xa0", $normGrid]);
                if ($normSeller !== '' && $normSeller !== $normGrid) {
                    $q->orWhereRaw("UPPER(TRIM(REPLACE(sku, ?, ' '))) = ?", ["\xc2\xa0", $normSeller]);
                }
                if ($compact !== '') {
                    $q->orWhereRaw(
                        "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), ?, ' '), ' ', '')) = ?",
                        ["\xc2\xa0", $compact]
                    );
                }
            })
            ->get();

        $sheet = AmazonDatasheet::pickBestForProductSku($gridSku, $candidates);
        if (! $sheet) {
            Log::warning('Amazon pushed-price pull: no amazon_datsheets row', [
                'sku' => $gridSku,
                'seller_sku' => $sellerSku,
            ]);

            return false;
        }

        $sheet->price = $price;
        $sheet->save();
        $this->syncBuyboxCustomerPrice($gridSku, $sellerSku, $price);

        return true;
    }

    /**
     * Keep the Buy Box overlay on the same customer price the pull just observed.
     * A stale our_listing_price would otherwise put the old amount back on the grid.
     */
    private function syncBuyboxCustomerPrice(string $gridSku, string $sellerSku, float $price): void
    {
        if (! Schema::hasTable('amazon_buybox_data') || $price < 0.01) {
            return;
        }

        $keys = [];
        foreach ([$gridSku, $sellerSku] as $sku) {
            $norm = strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $sku)));
            if ($norm !== '') {
                $keys[$norm] = true;
            }
            $compact = AmazonDatasheet::normalizeSkuForLookup((string) $sku);
            if ($compact !== '') {
                $keys[$compact] = true;
            }
        }
        if ($keys === []) {
            return;
        }

        $rows = AmazonBuyboxData::query()
            ->where(function ($q) use ($keys) {
                foreach (array_keys($keys) as $i => $key) {
                    $method = $i === 0 ? 'whereRaw' : 'orWhereRaw';
                    $q->{$method}(
                        "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), ?, ' '), ' ', '')) = ?",
                        ["\xc2\xa0", str_replace(' ', '', $key)]
                    );
                    $q->orWhereRaw(
                        "UPPER(TRIM(REPLACE(sku, ?, ' '))) = ?",
                        ["\xc2\xa0", $key]
                    );
                }
            })
            ->get();

        foreach ($rows as $row) {
            $ship = is_numeric($row->our_shipping) ? (float) $row->our_shipping : 0.0;
            $row->our_listing_price = round($price, 2);
            $row->our_landed_price = round($price + $ship, 2);
            if ($row->is_buy_box_winner) {
                $row->buybox_listing_price = round($price, 2);
                $bbShip = is_numeric($row->buybox_shipping) ? (float) $row->buybox_shipping : $ship;
                $row->buybox_landed_price = round($price + $bbShip, 2);
            }
            $row->save();
        }
    }

    private function pause(int $delayMs): void
    {
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }
}
