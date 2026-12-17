<?php

namespace App\Support\Marketplace;

use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayDataView;
use App\Models\EbayMetric;
use App\Models\EbayThreeDataView;
use App\Models\EbayTwoDataView;
use App\Models\ShopifySku;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;

/**
 * eBay 1/2/3 Push Prc (same flow as Amazon): only the S PRC saved for the SKU is pushed.
 */
final class EbaySpricePush
{
    private const MAP = [
        'ebay1' => [EbayMetric::class, EbayDataView::class, EbayApiService::class],
        'ebay2' => [Ebay2Metric::class, EbayTwoDataView::class, Ebay2ApiService::class],
        'ebay3' => [Ebay3Metric::class, EbayThreeDataView::class, EbayThreeApiService::class],
    ];

    public static function supports(string $channel): bool
    {
        return isset(self::MAP[$channel]);
    }

    /** Minutes eBay gets before a price it accepted but did not apply is pushed again. */
    public const REJECTED_COOLDOWN_MINUTES = 180;

    /**
     * Set when a push succeeded but the pulled live price still differs (eBay ignored the revise), so the
     * 10-minute catch-up does not re-push the same SKU at the same price over and over.
     */
    public static function cooldownKey(string $channel, string $sku, float $price): string
    {
        return 'ebay_sprice_push_cooldown:'.$channel.':'.strtoupper(trim($sku)).':'.number_format($price, 2, '.', '');
    }

    public static function inCooldown(string $channel, string $sku, float $price): bool
    {
        try {
            return \Illuminate\Support\Facades\Cache::has(self::cooldownKey($channel, $sku, $price));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function startCooldown(string $channel, string $sku, float $price, int $minutes = self::REJECTED_COOLDOWN_MINUTES): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put(
                self::cooldownKey($channel, $sku, $price),
                1,
                now()->addMinutes($minutes)
            );
        } catch (\Throwable) {
            // ignore
        }
    }

    /** @return class-string|null */
    public static function metricClass(string $channel): ?string
    {
        return self::MAP[$channel][0] ?? null;
    }

    /** @return class-string|null */
    public static function viewClass(string $channel): ?string
    {
        return self::MAP[$channel][1] ?? null;
    }

    /**
     * Returns a block reason, or null when the push may go ahead.
     */
    public static function blockReason(?float $savedSprice, float $price, ?object $metric, ?float $inv = null): ?string
    {
        if ($price <= 0) {
            return 'Invalid price';
        }
        if ($inv !== null && $inv <= 0) {
            return 'INV 0';
        }
        if ($savedSprice === null || $savedSprice <= 0) {
            return 'No saved S PRC';
        }
        if (abs($savedSprice - $price) >= 0.005) {
            return 'Price $'.number_format($price, 2).' ≠ saved S PRC $'.number_format($savedSprice, 2);
        }
        if (! $metric || trim((string) ($metric->item_id ?? '')) === '') {
            return 'No eBay item_id';
        }
        if (EbayListingEnded::isEnded($metric->listing_status ?? null)) {
            return 'Ended listing';
        }
        if (EbayListingEnded::isNotListed($metric->listing_status ?? null)) {
            return 'Not listed on eBay (SKU missing from live listing)';
        }

        return null;
    }

    /**
     * Why a SKU can never take a price push right now (no live listing to revise), or null when it can.
     * Queueing such a SKU only produces a "failed" row again and again, so the queue endpoint drops it up front.
     */
    public static function unpushableReason(?object $metric): ?string
    {
        if (! $metric || trim((string) ($metric->item_id ?? '')) === '') {
            return 'No eBay item_id';
        }
        if (EbayListingEnded::isEnded($metric->listing_status ?? null)) {
            return 'Ended listing';
        }
        if (EbayListingEnded::isNotListed($metric->listing_status ?? null)) {
            return 'Not listed on eBay (SKU missing from live listing)';
        }

        return null;
    }

    /**
     * Splits queue tasks into those that can be pushed and those that cannot (see unpushableReason()).
     *
     * @param  list<array<string, mixed>>  $tasks  each with a "sku"
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>}  [pushable tasks, skipped SKU => reason]
     */
    public static function splitPushable(string $channel, array $tasks): array
    {
        $metricClass = self::MAP[$channel][0] ?? null;
        if (! $metricClass || $tasks === []) {
            return [$tasks, []];
        }
        $keys = [];
        foreach ($tasks as $t) {
            $k = strtoupper(trim((string) ($t['sku'] ?? '')));
            if ($k !== '') {
                $keys[$k] = true;
            }
        }
        $byKey = [];
        try {
            foreach (array_chunk(array_keys($keys), 400) as $chunk) {
                foreach ($metricClass::query()->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(sku))'), $chunk)->orderBy('id')->get() as $m) {
                    $byKey[strtoupper(trim((string) $m->sku))][] = $m;
                }
            }
        } catch (\Throwable) {
            return [$tasks, []]; // cannot tell: let the runner decide
        }

        $kept = [];
        $skipped = [];
        foreach ($tasks as $t) {
            $k = strtoupper(trim((string) ($t['sku'] ?? '')));
            $reason = $k === '' ? null : self::unpushableReason(isset($byKey[$k]) ? EbayListingEnded::preferLiveMetric($byKey[$k]) : null);
            if ($reason !== null) {
                $skipped[$k] = $reason;

                continue;
            }
            $kept[] = $t;
        }

        return [$kept, $skipped];
    }

    public static function savedSprice(string $channel, string $sku): ?float
    {
        $viewClass = self::MAP[$channel][1] ?? null;
        if (! $viewClass) {
            return null;
        }
        $row = $viewClass::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])
            ->first(['value']);
        $value = $row ? $row->value : null;
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (! is_array($value) || ! isset($value['SPRICE']) || ! is_numeric($value['SPRICE'])) {
            return null;
        }

        return round((float) $value['SPRICE'], 2);
    }

    /**
     * Shopify INV, the same INV the eBay pages show (blue badge = INV > 0). Missing SKU counts as 0.
     */
    public static function inventory(string $sku): float
    {
        $row = ShopifySku::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])
            ->first(['inv']);

        return (float) ($row->inv ?? 0);
    }

    public static function metric(string $channel, string $sku): ?object
    {
        $metricClass = self::MAP[$channel][0] ?? null;

        return $metricClass ? EbayListingEnded::preferredRow($metricClass, $sku) : null;
    }

    /**
     * Another task in this job already pushed this SKU at this price (re-queued before the page saw it).
     *
     * @param  array<int, mixed>  $tasks
     */
    public static function alreadyPushedInJob(array $tasks, int $index, string $sku, float $price): bool
    {
        $key = strtoupper(trim($sku));
        foreach ($tasks as $i => $t) {
            if ($i === $index || ! is_array($t) || ($t['status'] ?? '') !== 'ok') {
                continue;
            }
            if (strtoupper(trim((string) ($t['sku'] ?? ''))) !== $key) {
                continue;
            }
            if (($t['message'] ?? '') === 'negative SNROI') {
                continue;
            }
            if (abs((float) ($t['price'] ?? 0) - $price) < 0.005) {
                return true;
            }
        }

        return false;
    }

    /**
     * Live eBay Price already equal to $price (no API call needed).
     */
    public static function liveMatches(?object $metric, float $price): bool
    {
        $live = (float) ($metric->ebay_price ?? 0);

        return $live > 0 && abs($live - $price) < 0.005;
    }

    /**
     * @return array{success: bool, message: string, ebay_price?: float}
     */
    public static function push(string $channel, string $sku, float $price): array
    {
        if (! self::supports($channel)) {
            return ['success' => false, 'message' => 'Unsupported eBay channel'];
        }
        $price = round($price, 2);
        $metric = self::metric($channel, $sku);
        $reason = self::blockReason(self::savedSprice($channel, $sku), $price, $metric, self::inventory($sku));
        if ($reason !== null) {
            return ['success' => false, 'message' => 'Not pushed: '.$reason];
        }

        $api = app(self::MAP[$channel][2]);
        $itemId = (string) $metric->item_id;
        if (method_exists($api, 'reviseVariationPrice')) {
            // eBay 2 / 3: set the variation current price by SKU. Item-level StartPrice
            // is ignored on these multi-variation listings (21916618) and never shows in seller hub.
            $res = $api->reviseVariationPrice($itemId, $price, $sku);
        } elseif (self::reviseAsSingleListing($channel, $itemId)) {
            // Passing the SKU first tries a variation revise, which eBay rejects for a single listing
            // before the service falls back (3 calls). Item-level revise is 2 calls.
            $res = $api->reviseFixedPriceItem($itemId, $price, null, null);
            if (! (is_array($res) && ! empty($res['success'])) && self::looksMultiVariation($res)) {
                $res = $api->reviseFixedPriceItem($itemId, $price, null, $sku);
            }
        } else {
            $res = $api->reviseFixedPriceItem($itemId, $price, null, $sku);
        }
        $ok = is_array($res) && ! empty($res['success']);
        $msg = is_array($res) ? (string) ($res['message'] ?? ($ok ? 'Price updated' : 'eBay update failed')) : 'eBay update failed';
        if (! $ok && is_array($res) && ! empty($res['errors'])) {
            $msg .= ': '.(is_string($res['errors']) ? $res['errors'] : json_encode($res['errors']));
        }

        if ($ok) {
            self::storeAcceptedPrice($metric, $price);
        }

        return $ok
            ? ['success' => true, 'message' => $msg, 'ebay_price' => $price]
            : ['success' => false, 'message' => $msg];
    }

    /**
     * eBay 1 only: no other SKU in our metrics shares this item_id.
     */
    private static function reviseAsSingleListing(string $channel, string $itemId): bool
    {
        if ($channel !== 'ebay1' || trim($itemId) === '') {
            return false;
        }
        try {
            $skus = EbayMetric::query()
                ->where('item_id', $itemId)
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->pluck('sku')
                ->map(fn ($s) => strtoupper(trim((string) $s)))
                ->unique();

            return $skus->count() === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Item-level price was ignored because the listing has variations; retry with the SKU.
     */
    public static function looksMultiVariation($res): bool
    {
        if (! is_array($res)) {
            return false;
        }
        $blob = strtolower(json_encode([$res['message'] ?? '', $res['errors'] ?? '']) ?: '');

        return str_contains($blob, 'multi-variation')
            || str_contains($blob, 'variation sku')
            || str_contains($blob, 'variation listings')
            || str_contains($blob, '21916618');
    }

    public static function storeAcceptedPriceFor(string $channel, string $sku, float $price): void
    {
        $metric = self::supports($channel) ? self::metric($channel, $sku) : null;
        if ($metric) {
            self::storeAcceptedPrice($metric, $price);
        }
    }

    /**
     * eBay accepted the revise, so its listing price is now $price. Store it on this SKU's metric row,
     * otherwise the page keeps the SKU blue (old Price ≠ S PRC) and re-queues it on every reload.
     */
    private static function storeAcceptedPrice(object $metric, float $price): void
    {
        if (! $metric instanceof \Illuminate\Database\Eloquent\Model) {
            return;
        }
        try {
            $metric->ebay_price = $price;
            $metric->save();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('eBay S PRC push: could not store accepted price', [
                'sku' => $metric->sku ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
