<?php

namespace App\Support\Marketplace;

use App\Models\AmazonListingRaw;
use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\Temu2Metric;
use App\Models\Temu2Pricing;
use App\Models\Temu3Metric;
use App\Models\TemuMetric;
use App\Services\AmazonSpApiService;
use App\Services\Temu2ApiService;
use App\Services\Temu3ApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Detect whether a draft SKU is already live on a marketplace
 * and validate LitCommerce-style required listing fields.
 */
class ListingManagerPublishStatus
{
    /**
     * @return array{listed: bool, listing_id: string|null, source: string}
     */
    public static function check(string $channelName, string $sku, bool $allowLiveLookup = false): array
    {
        $sku = trim($sku);
        $key = ListingChannelCounts::normalize($channelName);
        if ($sku === '' || $key === '') {
            return ['listed' => false, 'listing_id' => null, 'source' => 'none'];
        }

        if (in_array($key, ['amazon', 'amazonfba', 'amz', 'amzfbm'], true)) {
            $live = self::amazonLiveOnSellerCentral($sku);
            if ($live['found'] ?? false) {
                // Seller Central has the SKU, but Active means a buyer can buy it. Without BUYABLE the offer is
                // inactive / suppressed / out of stock, so it must not be counted as listed.
                if (($live['buyable'] ?? null) === false) {
                    return [
                        'listed' => false,
                        'not_buyable' => true,
                        'listing_id' => (string) ($live['asin'] ?? ''),
                        'source' => 'amazon_listings_api',
                        'amazon_status' => implode(', ', (array) ($live['statuses'] ?? [])),
                    ];
                }

                return [
                    'listed' => true,
                    'listing_id' => (string) ($live['asin'] ?? ''),
                    'source' => 'amazon_listings_api',
                ];
            }
            if ($live['checked'] ?? false) {
                return ['listed' => false, 'listing_id' => null, 'source' => 'amazon_listings_api'];
            }
            $asin = self::amazonAsinForSku($sku);

            return ['listed' => $asin !== null, 'listing_id' => $asin, 'source' => 'amazon_listings'];
        }

        if (in_array($key, ['ebay2', 'ebaytwo'], true) && Schema::hasTable('ebay_2_metrics')) {
            $id = self::ebayLiveId(Ebay2Metric::class, $sku);

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => 'ebay_2_metrics.item_id'];
        }
        if (in_array($key, ['ebay', 'ebay1', 'ebayone'], true) && class_exists(EbayMetric::class)) {
            $id = self::ebayLiveId(EbayMetric::class, $sku);

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => 'ebay_metrics.item_id'];
        }
        if (in_array($key, ['ebay3', 'ebaythree'], true) && class_exists(Ebay3Metric::class)) {
            $id = self::ebayLiveId(Ebay3Metric::class, $sku);

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => 'ebay_3_metrics.item_id'];
        }
        if ($key === 'temu' && class_exists(TemuMetric::class)) {
            $id = self::idFromColumn(TemuMetric::class, $sku, 'goods_id', true);

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => 'temu_metrics.goods_id'];
        }
        if (in_array($key, ['temu2', 'temutwo'], true) && class_exists(Temu2Metric::class)) {
            $id = self::idFromColumn(Temu2Metric::class, $sku, 'goods_id', true);
            if ($id !== null) {
                return ['listed' => true, 'listing_id' => $id, 'source' => 'temu2_metrics.goods_id'];
            }
            if (Schema::hasTable('temu2_pricing')) {
                $id = self::idFromColumn(Temu2Pricing::class, $sku, 'goods_id', true);
                if ($id !== null) {
                    return ['listed' => true, 'listing_id' => $id, 'source' => 'temu2_pricing.goods_id'];
                }
            }
            $id = $allowLiveLookup ? self::temu2LiveGoodsId($sku) : null;

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => $allowLiveLookup ? 'temu2_api' : 'temu2_metrics.goods_id'];
        }
        if (in_array($key, ['temu3', 'temuthree'], true) && Schema::hasTable('temu3_metrics')) {
            $id = self::idFromColumn(Temu3Metric::class, $sku, 'goods_id', true);
            if ($id !== null) {
                return ['listed' => true, 'listing_id' => $id, 'source' => 'temu3_metrics.goods_id'];
            }
            $id = $allowLiveLookup ? self::temuLiveGoodsId('temu3', Temu3ApiService::class, $sku) : null;

            return ['listed' => $id !== null, 'listing_id' => $id, 'source' => $allowLiveLookup ? 'temu3_api' : 'temu3_metrics.goods_id'];
        }

        $cfg = ChannelListingRegistry::get($key)
            ?? ChannelListingRegistry::get(match ($key) {
                'ebay3' => 'ebaythree',
                'tiktok' => 'tiktokshop',
                'tiktok2' => 'tiktokshop2',
                'bestbuy' => 'bestbuyusa',
                'facebookmarketplace' => 'fbmarketplace',
                'shopify' => 'shopifyb2c',
                default => $key,
            });

        if ($cfg !== null) {
            $map = ChannelListingRegistry::loadListedIds($cfg, [$sku]);
            $id = trim((string) ($map[strtolower($sku)] ?? ''));
            if ($id !== '') {
                return [
                    'listed' => true,
                    'listing_id' => $id,
                    'source' => 'channel_registry',
                ];
            }
        }

        return ['listed' => false, 'listing_id' => null, 'source' => 'none'];
    }

    /**
     * These channels keep stale local metric rows (SKU-as-ID / fuzzy aliases).
     * Listing Manager Active must mean "published from this app", not "found in cache".
     */
    public static function requiresAppPublishForActive(string $channelName): bool
    {
        $key = ListingChannelCounts::normalize($channelName);

        return in_array($key, [
            'topdawg',
            'shein',
            'aliexpress',
            'newegg',
            'neweggb2c',
            'neweggb2b',
            'macys',
            'macy',
            'bestbuy',
            'bestbuyusa',
            'purchasingpower',
        ], true);
    }

    public static function wasPublishedFromListingManager(?string $notes): bool
    {
        return is_string($notes) && stripos($notes, 'via Listing Manager') !== false;
    }

    /**
     * Does the marketplace catalog already have this SKU (active OR inactive)?
     *
     * "Active" in Listing Manager is deliberately strict for app-only channels, but an update
     * (images, title, price) must still be possible for a product that exists on the marketplace
     * — e.g. a Newegg item that is inactive because it has no images yet.
     *
     * @return array{exists: bool, listing_id: ?string, state: string, source: string}
     */
    public static function existsOnMarketplace(string $channelName, string $sku): array
    {
        $key = ListingChannelCounts::normalize($channelName);
        $live = self::check($channelName, $sku);
        $exists = (bool) ($live['listed'] ?? false);
        $listingId = $exists ? (string) ($live['listing_id'] ?? '') : null;
        $state = $exists ? 'unknown' : 'missing';

        if ($exists && in_array($key, ['newegg', 'neweggb2c', 'neweggb2b'], true)) {
            try {
                $details = app(\App\Services\MarketplaceManager\NeweggLiveListingsService::class)
                    ->liveDetailsByProductIds(array_filter([$listingId, trim($sku)]));
                $row = $details[$listingId] ?? $details[trim($sku)] ?? null;
                if (is_array($row) && in_array($row['state'] ?? '', ['active', 'inactive'], true)) {
                    $state = $row['state'];
                }
            } catch (\Throwable) {
                // state stays unknown
            }
        }

        return [
            'exists' => $exists,
            'listing_id' => $listingId !== '' ? $listingId : null,
            'state' => $state,
            'source' => (string) ($live['source'] ?? 'none'),
        ];
    }

    /**
     * Live Seller Central listing check (cached). listed only when Amazon returns an ASIN.
     *
     * @return array{checked: bool, found: bool, seller_sku?: string, asin?: string, status?: string|null, title?: string|null, quantity?: int|null, message?: string}
     */
    public static function amazonLiveOnSellerCentral(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['checked' => true, 'found' => false, 'message' => 'SKU is required.'];
        }
        $key = self::amazonLiveCacheKey($sku);
        $cached = Cache::get($key);
        if (is_array($cached) && array_key_exists('checked', $cached)) {
            return $cached;
        }
        try {
            $inspect = app(AmazonSpApiService::class)->inspectSellerCentralListing($sku);
        } catch (\Throwable $e) {
            return ['checked' => false, 'found' => false, 'message' => $e->getMessage()];
        }
        if ($inspect['checked'] ?? false) {
            Cache::put(
                $key,
                $inspect,
                ($inspect['found'] ?? false) ? now()->addMinutes(20) : now()->addMinutes(2)
            );
        }

        return $inspect;
    }

    public static function forgetAmazonLiveCache(string $sku): void
    {
        $sku = trim($sku);
        if ($sku === '') {
            return;
        }
        Cache::forget(self::amazonLiveCacheKey($sku));
    }

    private static function amazonLiveCacheKey(string $sku): string
    {
        return 'lm_amazon_sc:'.mb_strtolower(trim($sku));
    }

    public static function amazonAsinForSku(string $sku): ?string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        if (Schema::hasTable('amazon_listings_raw')) {
            $row = AmazonListingRaw::query()
                ->whereRaw('LOWER(TRIM(seller_sku)) = ?', [mb_strtolower($sku)])
                ->orderByDesc('id')
                ->first(['asin1']);
            $asin = trim((string) ($row->asin1 ?? ''));
            if ($asin !== '') {
                return $asin;
            }
        }

        if (Schema::hasTable('amazon_metrics') && Schema::hasColumn('amazon_metrics', 'asin')) {
            $asin = trim((string) (DB::table('amazon_metrics')
                ->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])
                ->orderByDesc('id')
                ->value('asin') ?? ''));
            if ($asin !== '') {
                return $asin;
            }
        }

        return null;
    }

    /**
     * Temu 2 metric rows lose goods_id after a mall-mismatch reset, so fall back to the live
     * catalog. That scan pages the whole store; misses are cached so the product window stays fast.
     */
    private static function temu2LiveGoodsId(string $sku): ?string
    {
        return self::temuLiveGoodsId('temu2', Temu2ApiService::class, $sku);
    }

    /**
     * @param  class-string  $apiClass
     */
    private static function temuLiveGoodsId(string $slug, string $apiClass, string $sku): ?string
    {
        $cacheKey = 'lm_'.$slug.'_live_gid:'.mb_strtolower(trim($sku));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }
        try {
            $id = trim((string) (app($apiClass)->getGoodsIdBySku($sku) ?? ''));
        } catch (\Throwable) {
            return null;
        }
        if (strcasecmp($id, trim($sku)) === 0) {
            $id = '';
        }
        Cache::put($cacheKey, $id, $id !== '' ? now()->addDay() : now()->addHours(6));

        return $id !== '' ? $id : null;
    }

    /**
     * @param  class-string  $model
     */
    /**
     * eBay item id of the SKU's live listing. An ended, unsold, deleted or missing listing is not live
     * even while its old item id is still stored (same rule as the Missing L tab).
     *
     * @param  class-string  $model
     */
    private static function ebayLiveId(string $model, string $sku): ?string
    {
        try {
            $row = EbayListingEnded::preferredRow($model, $sku);
        } catch (\Throwable) {
            $row = null;
        }
        if (! $row) {
            return null;
        }
        $status = strtoupper(trim((string) ($row->listing_status ?? '')));
        if (EbayListingEnded::isEnded($status) || EbayListingEnded::isNotListed($status)) {
            return null;
        }
        $id = trim((string) ($row->item_id ?? ''));
        if ($id === '' || strcasecmp($id, $sku) === 0 || str_starts_with(strtoupper($id), 'UNSOLD-')) {
            return null;
        }

        return $id;
    }

    private static function idFromColumn(string $model, string $sku, string $column, bool $rejectSku): ?string
    {
        $row = $model::query()
            ->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])
            ->orderByDesc('id')
            ->first([$column, 'sku']);
        if (! $row) {
            return null;
        }
        $id = trim((string) ($row->{$column} ?? ''));
        if ($id === '') {
            return null;
        }
        if ($rejectSku && strcasecmp($id, $sku) === 0) {
            return null;
        }

        return $id;
    }

    /**
     * LitCommerce-style readiness with per-tab errors.
     *
     * @param  array<string, mixed>|null  $details
     * @return array{
     *   ready: bool,
     *   missing: list<string>,
     *   tab_errors: array<string, list<string>>,
     *   ui_status: string,
     *   banners: list<string>
     * }
     */
    public static function readiness(
        ?string $title,
        mixed $price,
        mixed $quantity,
        ?array $details,
        string $status = 'draft',
        ?string $channelName = null
    ): array {
        $details = is_array($details) ? $details : [];
        $limits = ListingManagerAmazonHydrator::limitsForChannel($channelName);
        $titleLimit = max(1, (int) ($limits['title'] ?? 80));
        $descLimit = max(1, (int) ($limits['description'] ?? 500000));

        $tabErrors = [
            'identifiers' => [],
            'title_description' => [],
            'images' => [],
            'pricing' => [],
            'category' => [],
            'business_policies' => [],
            'auto_relist' => [],
            'logistics' => [],
        ];

        $titleTrim = trim((string) $title);
        if ($titleTrim === '') {
            $tabErrors['title_description'][] = 'Title is required.';
        } elseif (mb_strlen($titleTrim) > $titleLimit) {
            $tabErrors['title_description'][] = "Title must be {$titleLimit} characters or less.";
        }

        $desc = trim((string) ($details['description'] ?? ''));
        if ($desc === '') {
            $tabErrors['title_description'][] = 'Description is required.';
        } elseif (mb_strlen($desc) > $descLimit && empty($details['allow_long_description'])) {
            $tabErrors['title_description'][] = "Description must be {$descLimit} characters or less.";
        }

        $images = $details['images'] ?? [];
        if (! is_array($images)) {
            $images = [];
        }
        $images = array_values(array_filter(array_map(fn ($u) => trim((string) $u), $images)));
        $imageUrl = trim((string) ($details['image_url'] ?? ''));
        if ($images === [] && $imageUrl === '') {
            $tabErrors['images'][] = 'At least one image is required.';
        }

        if ($price === null || $price === '' || (float) $price <= 0) {
            $tabErrors['pricing'][] = 'Price is required.';
        }
        if ($quantity === null || $quantity === '') {
            $tabErrors['pricing'][] = 'Quantity is required.';
        } elseif ((int) $quantity < 0) {
            $tabErrors['pricing'][] = 'Quantity cannot be negative.';
        }

        $channelKey = ListingChannelCounts::normalize((string) $channelName);
        $family = ListingManagerEditorProfile::family($channelKey);
        $isEbay = $family === 'ebay';
        $isTiktok = $family === 'tiktok';
        $isTemu = $family === 'temu';
        $isReverb = $family === 'reverb';
        $isAmazon = $family === 'amazon';
        $isNewegg = $family === 'newegg';
        $isFaire = $family === 'faire';
        $isWayfair = $family === 'wayfair';
        $isMirakl = $family === 'mirakl';
        $isTopdawg = $family === 'topdawg';
        $isShein = $family === 'shein';
        $isAliexpress = $family === 'aliexpress';

        if ($isEbay) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '' || ! preg_match('/^\d+$/', $categoryId)) {
                $tabErrors['category'][] = 'Primary category is required.';
            }
            $condition = trim((string) ($details['condition'] ?? ''));
            if ($condition === '' || strcasecmp($condition, 'Please select') === 0) {
                $tabErrors['category'][] = 'Condition is required.';
            }

            // Ebay 1 / 3 attach this store's live policies (or policy names) at publish.
            if (! self::usesLiveEbayPolicies($channelName)) {
                foreach (['shipping_policy_id' => 'Shipping Policy', 'payment_policy_id' => 'Payment Policy', 'return_policy_id' => 'Return Policy'] as $key => $label) {
                    if (trim((string) ($details[$key] ?? '')) === '') {
                        $tabErrors['business_policies'][] = "{$label} is required.";
                    }
                }
            }
            if (trim((string) ($details['location_country'] ?? '')) === '') {
                $tabErrors['business_policies'][] = 'Item location country is required.';
            }
            if (trim((string) ($details['location_postal_code'] ?? '')) === '') {
                $tabErrors['business_policies'][] = 'Postal code is required.';
            }
        }

        if ($isTiktok || $isTemu) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '') {
                $tabErrors['category'][] = $isTiktok
                    ? 'TikTok category is required. Search and select a leaf category.'
                    : 'Temu category ID is required.';
            } elseif ($isTiktok && ! preg_match('/^\d+$/', $categoryId)) {
                $tabErrors['category'][] = 'Select a TikTok category from search. “'.$categoryId.'” is not a TikTok category ID.';
            }
            $weightLb = trim((string) ($details['package_weight_lb'] ?? ''));
            $weightOz = trim((string) ($details['package_weight_oz'] ?? ''));
            $weightOk = ((float) $weightLb + ((float) $weightOz / 16)) > 0;
            if (! $weightOk) {
                $tabErrors['logistics'][] = 'Package weight is required.';
            }
        }

        if ($isNewegg) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '' || ! preg_match('/^\d+$/', $categoryId)) {
                $tabErrors['category'][] = 'Newegg subcategory is required. Search Seller Portal categories and select a leaf.';
            }
        }

        if ($isMirakl) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '') {
                $tabErrors['category'][] = 'Mirakl category is required. Search and select a category, or type the category code.';
            }
        }

        if ($isTopdawg) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            $categoryName = trim((string) ($details['primary_category_path'] ?? $details['category_name'] ?? ''));
            if ($categoryId === '' && $categoryName === '') {
                $tabErrors['category'][] = 'TopDawg category is required. Search and select a department / section / category.';
            }
            if (! ((float) ($details['package_length'] ?? 0) > 0)
                || ! ((float) ($details['package_width'] ?? 0) > 0)
                || ! ((float) ($details['package_height'] ?? 0) > 0)) {
                $tabErrors['logistics'][] = 'Package dimensions are required.';
            }
            $weightLb = ((float) ($details['package_weight_lb'] ?? 0)) + (((float) ($details['package_weight_oz'] ?? 0)) / 16);
            if ($weightLb <= 0) {
                $tabErrors['logistics'][] = 'Package weight is required.';
            }
        }

        if ($isShein) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '' || ! preg_match('/^\d+$/', $categoryId)) {
                $tabErrors['category'][] = 'Shein category is required. Search and select a leaf category.';
            }
        }

        if ($isAliexpress) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '' || ! preg_match('/^\d+$/', $categoryId)) {
                $tabErrors['category'][] = 'AliExpress category is required. Search and select a leaf category, or type a category ID.';
            }
        }

        if ($isFaire) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            if ($categoryId === '') {
                $tabErrors['category'][] = 'Faire product type is required.';
            }
        }

        if ($isWayfair) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            $categoryName = trim((string) ($details['category_name'] ?? $details['primary_category_path'] ?? ''));
            if (! WayfairPartnerClassCatalog::isUsableClassId($categoryId) && $categoryName === '') {
                $tabErrors['category'][] = 'Wayfair class is required. Search and select a class.';
            }
            if (trim((string) ($details['color'] ?? '')) === '') {
                $tabErrors['identifiers'][] = 'Color is required.';
            }
            if (trim((string) ($details['country_of_origin'] ?? '')) === '') {
                $tabErrors['identifiers'][] = 'Country of origin is required.';
            }
            $length = (float) ($details['package_length'] ?? 0);
            $width = (float) ($details['package_width'] ?? 0);
            $height = (float) ($details['package_height'] ?? 0);
            if ($length <= 0 || $width <= 0 || $height <= 0) {
                $tabErrors['logistics'][] = 'Package length, width, and height are required.';
            }
            $weightLb = (float) ($details['package_weight_lb'] ?? 0);
            $weightOz = (float) ($details['package_weight_oz'] ?? 0);
            if (($weightLb + ($weightOz / 16)) <= 0) {
                $tabErrors['logistics'][] = 'Package weight is required.';
            }
            $answers = is_array($details['wayfair_answers'] ?? null) ? $details['wayfair_answers'] : [];
            foreach (is_array($details['wayfair_required_ids'] ?? null) ? $details['wayfair_required_ids'] : [] as $questionId) {
                $questionId = trim((string) $questionId);
                if ($questionId === '') {
                    continue;
                }
                if (trim((string) ($answers[$questionId] ?? '')) === '') {
                    $tabErrors['category'][] = 'Complete all required Wayfair class questions.';
                    break;
                }
            }
        }

        if ($isAmazon) {
            $productType = trim((string) ($details['product_type'] ?? $details['category'] ?? $details['primary_category_id'] ?? ''));
            if ($productType === '' || preg_match('/^\d+$/', $productType)) {
                $tabErrors['category'][] = 'Amazon product type is required.';
            }
            $hasBullet = false;
            foreach (['bullet_1', 'bullet_2', 'bullet_3', 'bullet_4', 'bullet_5'] as $bulletKey) {
                if (trim((string) ($details[$bulletKey] ?? '')) !== '') {
                    $hasBullet = true;
                    break;
                }
            }
            if (! $hasBullet) {
                $tabErrors['title_description'][] = 'At least one bullet point is required.';
            }
            if (trim((string) ($details['color'] ?? '')) === '') {
                $tabErrors['identifiers'][] = 'Color is required.';
            }
            if (trim((string) ($details['country_of_origin'] ?? '')) === '') {
                $tabErrors['identifiers'][] = 'Country of origin is required.';
            }
            if (trim((string) ($details['dangerous_goods_regulations'] ?? '')) === '') {
                $tabErrors['identifiers'][] = 'Dangerous goods regulations is required.';
            }
            $listPrice = $details['list_price'] ?? '';
            if (($listPrice === '' || (float) $listPrice <= 0) && ((float) $price <= 0)) {
                $tabErrors['pricing'][] = 'List price is required.';
            }
            $length = (float) ($details['package_length'] ?? 0);
            $width = (float) ($details['package_width'] ?? 0);
            $height = (float) ($details['package_height'] ?? 0);
            if ($length <= 0 || $width <= 0 || $height <= 0) {
                $tabErrors['logistics'][] = 'Package length, width, and height are required.';
            }
            $weightLb = (float) ($details['package_weight_lb'] ?? 0);
            $weightOz = (float) ($details['package_weight_oz'] ?? 0);
            if (($weightLb + ($weightOz / 16)) <= 0) {
                $tabErrors['logistics'][] = 'Package weight is required.';
            }
        }

        if ($isReverb) {
            $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_uuid'] ?? ''));
            if ($categoryId === '') {
                $tabErrors['category'][] = 'Reverb category is required. Search and select a Reverb category.';
            }
            if (trim((string) ($details['make'] ?? '')) === '') {
                $tabErrors['category'][] = 'Make is required.';
            }
            if (trim((string) ($details['model'] ?? '')) === '') {
                $tabErrors['category'][] = 'Model is required.';
            }
            $conditionOk = trim((string) ($details['condition_name'] ?? '')) !== ''
                || trim((string) ($details['condition_uuid'] ?? '')) !== '';
            if (! $conditionOk) {
                $tabErrors['category'][] = 'Condition is required.';
            }
            $shippingProfile = trim((string) ($details['shipping_profile_id'] ?? ''));
            $localPickup = filter_var($details['local_pickup_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $rates = $details['shipping_rates'] ?? [];
            $hasRates = is_array($rates) && $rates !== [];
            if ($shippingProfile === '' && ! $localPickup && ! $hasRates) {
                $tabErrors['logistics'][] = 'Set a shipping profile, shipping rates, or local pickup.';
            }
        }

        $missing = [];
        $banners = [];
        foreach ($tabErrors as $tab => $errors) {
            if ($errors === []) {
                continue;
            }
            $missing = array_merge($missing, $errors);
            $label = match ($tab) {
                'identifiers' => 'Product Identifiers',
                'title_description' => 'Title & Description',
                'pricing' => ($isEbay ? 'Pricing' : 'Price & Stock'),
                'category' => $isAmazon ? 'Product Type' : ($isTiktok ? 'TikTok Category' : ($isTemu ? 'Temu Category' : ($isNewegg ? 'Newegg Category' : ($isReverb ? 'Reverb Details' : ($isMirakl ? 'Category' : 'Category'))))),
                'business_policies' => $family === 'ebay' ? 'Business Policies' : ($isReverb ? 'Shipping & Package' : 'Warehouse & Package'),
                'auto_relist' => 'Auto Relist',
                'logistics' => $isAmazon ? 'Packaging' : ($isTiktok ? 'Warehouse & Package' : ($isReverb ? 'Shipping & Package' : 'Package')),
                default => ucfirst(str_replace('_', ' ', $tab)),
            };
            $banners[] = "{$label} tab is missing required information. Please fill in those required fields.";
        }

        $ready = $missing === [];
        $uiStatus = 'Missing Info';
        if (in_array($status, ['listed', 'active'], true)) {
            $uiStatus = 'Active';
        } elseif ($status === 'queued') {
            $uiStatus = 'Publishing…';
        } elseif ($status === 'failed') {
            // A failed publish must not look like "Ready" — the reason lives in the draft notes.
            $uiStatus = 'Failed';
        } elseif ($ready) {
            $uiStatus = 'Ready';
        }

        return [
            'ready' => $ready,
            'missing' => $missing,
            'tab_errors' => $tabErrors,
            'ui_status' => $uiStatus,
            'banners' => $banners,
        ];
    }

    /**
     * Normalize draft listing_details to LitCommerce field set.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function normalizeDetails(array $details): array
    {
        $images = $details['images'] ?? [];
        if (! is_array($images)) {
            $images = [];
        }
        $imageUrl = trim((string) ($details['image_url'] ?? ''));
        if ($imageUrl !== '' && $images === []) {
            $images = [$imageUrl];
        }
        $images = array_values(array_filter(array_map(fn ($u) => trim((string) $u), $images)));
        if ($images !== [] && $imageUrl === '') {
            $imageUrl = $images[0];
        }

        $specifics = $details['item_specifics'] ?? [];
        if (! is_array($specifics)) {
            $specifics = [];
        }
        $defaultBrand = trim((string) config('listing_manager.default_brand', '5 Core')) ?: '5 Core';
        $defaultManufacturer = trim((string) config('listing_manager.default_manufacturer', '5 Core')) ?: '5 Core';
        $defaultCondition = trim((string) config('listing_manager.default_condition', 'New')) ?: 'New';
        $brand = trim((string) ($details['brand'] ?? $details['vendor'] ?? '')) ?: $defaultBrand;
        $manufacturer = trim((string) ($details['manufacturer'] ?? '')) ?: $defaultManufacturer;
        $brand = preg_replace('/\s+Inc\.?$/i', '', $brand) ?: $brand;
        $manufacturer = preg_replace('/\s+Inc\.?$/i', '', $manufacturer) ?: $manufacturer;
        $brand = trim((string) $brand) ?: $defaultBrand;
        $manufacturer = trim((string) $manufacturer) ?: $defaultManufacturer;
        $mpn = trim((string) ($details['mpn'] ?? ($specifics['MPN'] ?? '')));
        $upc = trim((string) ($details['upc'] ?? ($specifics['UPC'] ?? '')));
        if ($brand !== '') {
            $specifics['Brand'] = $brand;
        }
        if ($manufacturer !== '') {
            $specifics['Manufacturer'] = $manufacturer;
        }
        if ($mpn !== '') {
            $specifics['MPN'] = $mpn;
        }
        if ($upc !== '') {
            $specifics['UPC'] = $upc;
        }

        $defaults = (array) config('listing_manager.ebay2_defaults', []);
        $merged = array_merge([
            'description' => '',
            'condition' => 'New',
            'condition_id' => '1000',
            'condition_description' => '',
            'brand' => '',
            'manufacturer' => '',
            'mpn' => '',
            'upc' => '',
            'ean' => '',
            'isbn' => '',
            'epid' => '',
            'category' => '',
            'primary_category_id' => '',
            'primary_category_path' => '',
            'secondary_category_id' => '',
            'listing_format' => 'FixedPriceItem',
            'duration' => 'GTC',
            'image_url' => '',
            'images' => [],
            'bullet_1' => '',
            'bullet_2' => '',
            'bullet_3' => '',
            'bullet_4' => '',
            'bullet_5' => '',
            'item_specifics' => [],
            'location_city' => '',
            'location_country' => '',
            'location_postal_code' => '',
            'shipping_policy_id' => '',
            'payment_policy_id' => '',
            'return_policy_id' => '',
            'package_length' => '',
            'package_width' => '',
            'package_height' => '',
            'package_weight_lb' => '',
            'package_weight_oz' => '',
            'warehouse_id' => '',
            'make' => '',
            'model' => '',
            'finish' => '',
            'year' => '',
            'condition_name' => '',
            'condition_uuid' => '',
            'category_uuid' => '',
            'category_name' => '',
            'upc_does_not_apply' => false,
            'handmade' => false,
            'offers_enabled' => true,
            'has_inventory' => true,
            'local_pickup_only' => false,
            'shipping_profile_id' => '',
            'shipping_rates' => [],
            'videos' => [],
            'price_currency' => 'USD',
            'vat_percent' => '',
            'gallery_plus' => false,
            'best_offer' => false,
            'auto_relist' => false,
            'private_listing' => false,
            'publish_mode' => 'single',
            'variation_skus' => [],
            'parent_group' => '',
            'product_type' => '',
            'color' => '',
            'country_of_origin' => 'CN',
            'dangerous_goods_regulations' => 'not_applicable',
            'list_price' => '',
            'faire_tags' => [],
        ], $details, [
            'brand' => $brand,
            'manufacturer' => $manufacturer,
            'mpn' => $mpn,
            'upc' => $upc,
            'image_url' => $imageUrl,
            'images' => $images,
            'item_specifics' => $specifics,
            'condition' => $defaultCondition,
            'condition_id' => self::conditionId($defaultCondition),
            'condition_name' => trim((string) ($details['condition_name'] ?? ''))
                ?: (trim((string) config('listing_manager.default_reverb_condition', 'Brand New')) ?: 'Brand New'),
            'make' => trim((string) ($details['make'] ?? '')) ?: $brand,
        ]);

        foreach ([
            'location_city' => 'location_city',
            'location_country' => 'location_country',
            'location_postal_code' => 'location_postal_code',
        ] as $field => $cfgKey) {
            if (trim((string) ($merged[$field] ?? '')) === '' && trim((string) ($defaults[$cfgKey] ?? '')) !== '') {
                $merged[$field] = $defaults[$cfgKey];
            }
        }

        $merged['category_uuid'] = trim((string) ($merged['category_uuid'] ?? ''))
            ?: trim((string) ($merged['primary_category_id'] ?? ''));
        $merged['category_name'] = trim((string) ($merged['category_name'] ?? ''))
            ?: trim((string) ($merged['primary_category_path'] ?? ''));
        if ($merged['category_uuid'] !== '' && trim((string) ($merged['primary_category_id'] ?? '')) === '') {
            $merged['primary_category_id'] = $merged['category_uuid'];
        }
        if ($merged['category_name'] !== '' && trim((string) ($merged['primary_category_path'] ?? '')) === '') {
            $merged['primary_category_path'] = $merged['category_name'];
        }
        $tags = $merged['faire_tags'] ?? [];
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/', $tags) ?: [];
        }
        $cleanTags = [];
        foreach ((array) $tags as $tag) {
            $tag = mb_substr(trim((string) $tag), 0, 20);
            if ($tag === '') {
                continue;
            }
            $key = strtolower($tag);
            if (isset($cleanTags[$key])) {
                continue;
            }
            $cleanTags[$key] = $tag;
            if (count($cleanTags) >= 250) {
                break;
            }
        }
        $merged['faire_tags'] = array_values($cleanTags);
        if (! is_array($merged['shipping_rates'] ?? null)) {
            $decoded = json_decode((string) ($merged['shipping_rates'] ?? ''), true);
            $merged['shipping_rates'] = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($merged['videos'] ?? null)) {
            $videos = $merged['videos'] ?? [];
            $merged['videos'] = is_string($videos)
                ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $videos) ?: [])))
                : [];
        }
        $merged['publish_mode'] = strtolower(trim((string) ($merged['publish_mode'] ?? 'single'))) === 'variation'
            ? 'variation'
            : 'single';
        $variationSkus = $merged['variation_skus'] ?? [];
        if (! is_array($variationSkus)) {
            $variationSkus = [];
        }
        $merged['variation_skus'] = array_values(array_unique(array_filter(array_map(
            static fn ($sku) => trim((string) $sku),
            $variationSkus
        ))));
        $merged['parent_group'] = ListingManagerFamily::normalizeParentKey((string) ($merged['parent_group'] ?? ''));

        return $merged;
    }

    public static function conditionId(string $condition): string
    {
        $map = [
            'new' => '1000',
            'new other' => '1500',
            'new with defects' => '1750',
            'manufacturer refurbished' => '2000',
            'seller refurbished' => '2500',
            'refurbished' => '2500',
            'used' => '3000',
            'used excellent' => '3000',
            'for parts or not working' => '7000',
        ];

        return $map[strtolower(trim($condition))] ?? '1000';
    }

    public static function usesLiveEbayPolicies(?string $channelName): bool
    {
        $key = ListingChannelCounts::normalize((string) $channelName);

        return in_array($key, ['ebay', 'ebay1', 'ebayone', 'ebay3', 'ebaythree'], true);
    }
}
