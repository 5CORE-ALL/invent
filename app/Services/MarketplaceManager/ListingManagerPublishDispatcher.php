<?php

namespace App\Services\MarketplaceManager;

use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\ListingManagerChannelDraft;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\LmpStdPrice;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use App\Support\Marketplace\ListingManagerEbayTradingPublisher;
use App\Support\Marketplace\ListingManagerFamily;
use App\Support\Marketplace\VariationListingContent;
use App\Support\Marketplace\WayfairPartnerClassCatalog;
use Illuminate\Support\Facades\Schema;

class ListingManagerPublishDispatcher
{
    /**
     * @param  array<string, mixed>  $details
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    public function publish(ListingManagerChannelDraft $draft, array $details): array
    {
        $useVariationContent = $this->applyVariationListingContent($draft, $details);
        $details = ListingManagerAmazonHydrator::overlayDimWt($details, trim((string) $draft->seller_sku));
        if ($useVariationContent) {
            VariationListingContent::activate();
        }

        try {
        $channelName = (string) ($draft->channel->channel ?? '');
        $key = ListingChannelCounts::normalize($channelName);
        $sku = trim((string) $draft->seller_sku);

        if (in_array($key, ['amazon', 'amazonfba', 'amz', 'amzfbm'], true)) {
            return $this->publishAmazon($draft, $details);
        }
        if (in_array($key, ['ebay', 'ebay1', 'ebayone', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree'], true)) {
            return $this->publishEbay($key, $draft, $details);
        }
        if (self::supportsListingApi($channelName)) {
            $skus = $this->publishSkusForMode($draft, $details);
            $mode = $this->effectivePublishMode($details, $skus);
            $categoryId = $this->categoryIdFromDetails($details);
            $categoryUuid = trim((string) ($details['category_uuid'] ?? $details['primary_category_id'] ?? '')) ?: null;
            $categoryName = trim((string) ($details['primary_category_path'] ?? $details['category_name'] ?? '')) ?: null;
            $weightLb = null;
            $overrides = [];
            if (in_array($key, ['faire'], true) || str_contains($key, 'faire')) {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'taxonomy_type_id' => trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? '')),
                    'tags' => is_array($details['faire_tags'] ?? null) ? $details['faire_tags'] : [],
                ];
            }
            if (in_array($key, ['newegg', 'neweggb2c', 'neweggb2b'], true)) {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'quantity' => $draft->quantity !== null ? (int) $draft->quantity : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'upc' => trim((string) ($details['upc'] ?? '')),
                    'manufacturer' => trim((string) ($details['manufacturer'] ?? $details['brand'] ?? '5 Core')),
                    'newegg_feed_request_id' => trim((string) ($details['newegg_feed_request_id'] ?? '')),
                ];
            }
            if (in_array($key, ['topdawg', 'topdawginc', 'top-dawg', 'top_dawg'], true)) {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'quantity' => $draft->quantity !== null ? (int) $draft->quantity : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'brand' => trim((string) ($details['brand'] ?? '5 Core')),
                    'manufacturer' => trim((string) ($details['manufacturer'] ?? '5 Core')),
                    'upc' => trim((string) ($details['upc'] ?? '')),
                    'country_of_origin' => trim((string) ($details['country_of_origin'] ?? 'CN')),
                    'gender' => trim((string) ($details['gender'] ?? 'Unisex')),
                    'age_group' => trim((string) ($details['age_group'] ?? 'Adults')),
                    'condition' => trim((string) ($details['condition'] ?? $details['condition_name'] ?? 'New')),
                    'pack_of' => $details['pack_of'] ?? 1,
                    'cost' => $details['cost'] ?? $details['list_price'] ?? null,
                    'msrp' => $details['msrp'] ?? $details['list_price'] ?? null,
                    'category_id' => $categoryUuid,
                    'category_name' => $categoryName,
                ];
            }
            if ($key === 'alibaba') {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                ];
            }
            if ($key === 'aliexpress') {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                ];
            }
            if (MiraklListingPublishService::isMiraklListingChannel($key)) {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    // Draft values apply to this SKU only; sibling SKUs keep their Product Master data.
                    'sku' => $sku,
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'quantity' => $draft->quantity !== null ? (int) $draft->quantity : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'upc' => trim((string) ($details['upc'] ?? '')),
                    'brand' => trim((string) ($details['brand'] ?? '')),
                    'bullets' => array_values(array_filter(array_map(
                        static fn ($k) => trim((string) ($details[$k] ?? '')),
                        ['bullet_1', 'bullet_2', 'bullet_3', 'bullet_4', 'bullet_5']
                    ))),
                    // Save & Publish is an explicit request: re-push even if a local table already says listed.
                    'relist' => true,
                ];
            }
            if (DirectStoreListingPublishService::channelFor($key) !== null) {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'sku' => $sku,
                    'title' => trim((string) $draft->title),
                    'description' => trim((string) ($details['description'] ?? '')),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'quantity' => $draft->quantity !== null ? (int) $draft->quantity : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'upc' => trim((string) ($details['upc'] ?? '')),
                ];
            }
            if ($key === 'wayfair') {
                $images = is_array($details['images'] ?? null) ? $details['images'] : [];
                $overrides = [
                    'title' => trim((string) $draft->title),
                    'price' => $draft->price !== null ? (float) $draft->price : null,
                    'images' => array_values(array_filter(array_map(static fn ($url) => trim((string) $url), $images))),
                    'color' => trim((string) ($details['color'] ?? '')),
                    'country_of_origin' => trim((string) ($details['country_of_origin'] ?? '')),
                    'collection' => trim((string) ($details['wayfair_collection'] ?? '')),
                    'answers' => is_array($details['wayfair_answers'] ?? null) ? $details['wayfair_answers'] : [],
                ];
            }
            if ($mode === 'variation') {
                $overrides['images'] = [];
            }
            $result = app(ListingVariationPreviewService::class)->publishSkus(
                $skus !== [] ? $skus : [$sku],
                $key,
                false,
                $mode,
                trim((string) ($details['parent_group'] ?? '')),
                $categoryId,
                $categoryUuid,
                $categoryName,
                $weightLb,
                null,
                $overrides
            );
            if (! ($result['success'] ?? false)) {
                return $result;
            }

            return [
                'success' => true,
                'message' => $result['message'] ?? ('Published to '.$channelName.'.'),
                'item_id' => $result['goods_id'] ?? $result['item_id'] ?? null,
                'sibling_skus' => is_array($result['skus'] ?? null) ? $result['skus'] : $skus,
            ];
        }

        $url = ListingChannelCounts::listingUrl($channelName);
        $hint = $url
            ? ' Draft is ready. Finish publish on the channel listing page: '.$url
            : ' Draft is ready. Open the marketplace listing page to finish publish.';

        return [
            'success' => false,
            'message' => $channelName.' is connected for drafts and variation grouping. Direct API publish is not wired yet.'.$hint,
            'queued' => true,
        ];
        } finally {
            if ($useVariationContent) {
                VariationListingContent::deactivate();
            }
        }
    }

    public static function canDirectPublish(string $channelName): bool
    {
        return self::supportsListingApi($channelName);
    }

    /**
     * Channels whose publish takes longer than the web gateway allows (Mirakl P41/P42 polling,
     * Shein image uploads + category lookups, Newegg feed submission + result wait, TopDawg's
     * post-create live-catalog scan, Wayfair item submission) and therefore runs as a background
     * CLI process instead of inside the HTTP request.
     */
    public static function publishesInBackground(string $channelName): bool
    {
        $key = ListingChannelCounts::normalize($channelName);

        return MiraklListingPublishService::isMiraklListingChannel($channelName)
            || in_array($key, ['shein', 'newegg', 'neweggb2c', 'neweggb2b', 'topdawg', 'topdawginc', 'wayfair'], true);
    }

    /**
     * Normalized channel keys that can create or update a listing via API.
     *
     * @return list<string>
     */
    public static function listingApiChannelKeys(): array
    {
        return [
            'amazon', 'amazonfba', 'amz', 'amzfbm',
            'ebay', 'ebay1', 'ebayone',
            'ebay2', 'ebaytwo',
            'ebay3', 'ebaythree',
            'temu', 'temu1',
            'temu2', 'temutwo',
            'temu3', 'temuthree',
            'faire',
            'reverb', 'reverbcom',
            'wayfair',
            'aliexpress',
            'alibaba',
            'tiktok', 'tiktokshop', 'tiktok1',
            'tiktok2', 'tiktokshop2', 'tiktoktwo',
            'shein',
            'newegg', 'neweggb2c', 'neweggb2b',
            'topdawg',
            'macys', 'macy',
            'bestbuy', 'bestbuyusa',
            'purchasingpower',
            'pls', 'prolightsounds',
            'doba',
            'b5cb2b', 'business5coreb2b', 'business5core(b2b)',
        ];
    }

    /**
     * Channels that can create a new listing or update an existing one via API.
     */
    public static function supportsListingApi(string $channelName): bool
    {
        $key = ListingChannelCounts::normalize($channelName);

        return in_array($key, self::listingApiChannelKeys(), true);
    }

    /**
     * Variation listings take title, description, and bullets from the parent
     * row on Variation Title, Bullet Points and Description when those fields are filled.
     *
     * @param  array<string, mixed>  $details
     */
    private function applyVariationListingContent(ListingManagerChannelDraft $draft, array &$details): bool
    {
        $skus = $this->publishSkusForMode($draft, $details);
        if ($this->effectivePublishMode($details, $skus) !== 'variation') {
            return false;
        }

        $parent = ListingManagerFamily::normalizeParentKey((string) ($details['parent_group'] ?? ''));
        if ($parent === '') {
            $parent = ListingManagerFamily::parentKey((string) $draft->seller_sku);
        }
        $content = VariationListingContent::forParent($parent);
        $draft->title = $content['title'];
        $draft->syncOriginalAttribute('title');
        $details['title'] = $content['title'];
        $details['description'] = $content['description'];
        $details['bullets'] = implode("\n", $content['bullets']);
        foreach (['bullet_1', 'bullet_2', 'bullet_3', 'bullet_4', 'bullet_5'] as $i => $key) {
            $details[$key] = $content['bullets'][$i] ?? '';
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    private function publishAmazon(ListingManagerChannelDraft $draft, array $details): array
    {
        $sku = trim((string) $draft->seller_sku);
        if (! isset($details['price']) || (float) $details['price'] <= 0) {
            $details['price'] = $draft->price;
        }
        if (! isset($details['list_price']) || (float) $details['list_price'] <= 0) {
            $details['list_price'] = $details['price'] ?? $draft->price;
        }
        $skus = $this->publishSkusForMode($draft, $details);
        if ($skus === []) {
            $skus = $sku !== '' ? [$sku] : [];
        }

        $ok = [];
        $errors = [];
        $last = null;
        foreach ($skus as $rowSku) {
            $result = app(AmazonListingPublishService::class)->publishSku(
                $rowSku,
                $details,
                $rowSku === $sku ? (string) $draft->title : null,
                $rowSku === $sku && $draft->quantity !== null ? (int) $draft->quantity : null
            );
            if (! ($result['success'] ?? false)) {
                $errors[] = $rowSku.': '.trim((string) ($result['message'] ?? 'failed'));
                continue;
            }
            $ok[] = $rowSku;
            $last = $result;
        }

        if ($ok === []) {
            return $last ?? [
                'success' => false,
                'message' => $errors !== [] ? implode(' ', $errors) : 'Amazon publish failed.',
            ];
        }

        $message = $last['message'] ?? 'Published to Amazon.';
        if (count($ok) > 1) {
            $message = 'Published '.count($ok).' Amazon SKUs'.($errors !== [] ? ' (some siblings failed)' : '').'.';
        }

        return [
            'success' => true,
            'message' => $message,
            'item_id' => $last['goods_id'] ?? $last['item_id'] ?? null,
            'sibling_skus' => $ok,
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    private function publishEbay(string $key, ListingManagerChannelDraft $draft, array $details): array
    {
        $variations = $this->variationPayload($draft, $details);
        $parentGroup = ListingManagerFamily::normalizeParentKey((string) ($details['parent_group'] ?? ''));
        $parentSku = ($parentGroup !== '' ? ListingManagerFamily::parentRowSkuFromKey($parentGroup) : null)
            ?: ListingManagerFamily::parentRowSku((string) $draft->seller_sku)
            ?: (ListingManagerFamily::isParentSku((string) $draft->seller_sku)
                ? trim((string) $draft->seller_sku)
                : '');
        $listingSku = $variations !== [] && $parentSku !== ''
            ? $parentSku
            : trim((string) $draft->seller_sku);

        $existingId = trim((string) $draft->external_listing_id);
        if ($variations !== [] && $existingId !== '' && ! ListingManagerEbayTradingPublisher::itemHasVariations($key, $existingId)) {
            ListingManagerEbayTradingPublisher::endItem($key, $existingId, 'OtherListingError');
        }

        $publishDetails = array_merge($details, [
            'sku' => $listingSku,
            'title' => $draft->title,
            'price' => $draft->price,
            'quantity' => $draft->quantity,
            'variations' => $variations,
        ]);
        if (in_array($key, ['ebay3', 'ebaythree'], true)) {
            $publishDetails['best_offer'] = false;
        }

        $result = ListingManagerEbayTradingPublisher::publish($key, $publishDetails);

        if (! ($result['success'] ?? false)) {
            return $result;
        }

        $itemId = trim((string) ($result['item_id'] ?? ''));
        $skus = $variations !== []
            ? array_values(array_unique(array_filter(array_merge(
                [trim((string) $draft->seller_sku), $parentSku],
                array_map(fn ($row) => (string) $row['sku'], $variations)
            ))))
            : [trim((string) $draft->seller_sku)];
        $this->persistEbayMetrics($key, $skus, $itemId, (string) $draft->title, $draft->price, $draft->quantity);
        $upcNote = $this->pushUpcAfterPublish($key, $skus, $itemId);

        return [
            'success' => true,
            'message' => ($variations !== []
                ? ('Published variation listing with '.count($variations).' child SKUs.')
                : ($result['message'] ?? 'Published.')).($upcNote !== '' ? ' '.$upcNote : ''),
            'item_id' => $itemId !== '' ? $itemId : null,
            'sibling_skus' => $skus,
        ];
    }

    /**
     * A new eBay listing is published with UPC "Does not apply" (the publisher never sends real codes). Right after
     * publishing, the SKU's real UPC (CP Master, else Amazon) is set on the listing the same way the Data page's
     * Push UPC does, so eBay does not report "UPC: Not provided" until someone pushes the specifics.
     * Best effort: a failure only adds a note, the listing is already live.
     *
     * @param  list<string>  $skus
     */
    private function pushUpcAfterPublish(string $key, array $skus, string $itemId): string
    {
        $itemId = trim($itemId);
        if ($itemId === '' || ! preg_match('/^\d{9,15}$/', $itemId)) {
            return '';
        }
        try {
            $service = match (true) {
                in_array($key, ['ebay2', 'ebaytwo'], true) => app(\App\Services\Ebay2ApiService::class),
                in_array($key, ['ebay3', 'ebaythree'], true) => app(\App\Services\EbayThreeApiService::class),
                default => app(\App\Services\EbayApiService::class),
            };
            $codes = \App\Support\Marketplace\ProductUpc::forSkus(array_values(array_filter($skus, static fn ($s) => stripos((string) $s, 'PARENT ') !== 0)));
            $todo = [];
            foreach ($codes as $sku => $info) {
                $digits = preg_replace('/\D+/', '', (string) ($info['upc'] ?? '')) ?? '';
                if (preg_match('/^\d{8,14}$/', $digits) === 1) {
                    $todo[(string) $sku] = $digits;
                }
            }
            if ($todo === []) {
                return '';
            }
            $ctx = $service->tradingReviseContext();
            $item = $service->getItem($itemId);
            if (! is_array($item)) {
                return 'UPC not set yet (could not read the new listing back); use Push UPC on the Data page.';
            }
            $done = 0;
            $failed = [];
            foreach ($todo as $sku => $upc) {
                $res = \App\Services\Support\EbayTradingReviseItem::reviseUpc(
                    $ctx['endpoint'], $ctx['compatLevel'], $ctx['devId'], $ctx['appId'], $ctx['certId'], $ctx['siteId'], $ctx['authToken'],
                    $item, $sku, $upc
                );
                if ($res['success'] ?? false) {
                    $done++;
                } else {
                    $failed[] = $sku.': '.mb_substr((string) ($res['message'] ?? ''), 0, 120);
                }
            }
            if ($failed !== []) {
                \Illuminate\Support\Facades\Log::warning('eBay publish: UPC push failed', ['item_id' => $itemId, 'failed' => $failed]);

                return 'UPC set on '.$done.' SKU(s); not set for '.count($failed).' (use Push UPC on the Data page): '.implode(' | ', array_slice($failed, 0, 2));
            }

            return $done > 0 ? 'UPC set on '.$done.' SKU(s).' : '';
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('eBay publish: UPC push error', ['item_id' => $itemId, 'error' => $e->getMessage()]);

            return 'UPC not set yet; use Push UPC on the Data page.';
        }
    }

    /**
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    private function publishTemu2(string $sku): array
    {
        $result = app(Temu2ListingPublishService::class)->publish($sku);
        if (! ($result['success'] ?? false)) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['message'] ?? 'Published to Temu 2.',
            'item_id' => $result['goods_id'] ?? null,
            'sibling_skus' => is_array($result['skus'] ?? null) ? $result['skus'] : [$sku],
        ];
    }

    /**
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    private function publishFaire(string $sku): array
    {
        $result = app(FaireListingPublishService::class)->publishSkus([$sku], true);
        if (! ($result['success'] ?? false)) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['message'] ?? 'Published to Faire.',
            'item_id' => $result['goods_id'] ?? null,
            'sibling_skus' => is_array($result['skus'] ?? null) ? $result['skus'] : [$sku],
        ];
    }

    /**
     * @return array{success: bool, message: string, item_id?: string|null, sibling_skus?: list<string>}
     */
    private function publishReverb(string $sku): array
    {
        $result = app(ReverbListingPublishService::class)->publishSkus([$sku], false, 'single');
        if (! ($result['success'] ?? false)) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['message'] ?? 'Published to Reverb.',
            'item_id' => $result['goods_id'] ?? null,
            'sibling_skus' => is_array($result['skus'] ?? null) ? $result['skus'] : [$sku],
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     * @return list<array{sku: string, price: float, quantity: int, variation_label: string, upc: string}>
     */
    private function variationPayload(ListingManagerChannelDraft $draft, array $details): array
    {
        $selected = $this->publishSkusForMode($draft, $details);
        $explicit = strtolower(trim((string) ($details['publish_mode'] ?? '')));
        if (count($selected) < 2) {
            return [];
        }
        if ($explicit === 'single' && ! ListingManagerFamily::isParentSku((string) $draft->seller_sku)) {
            return [];
        }

        $parentGroup = ListingManagerFamily::normalizeParentKey((string) ($details['parent_group'] ?? ''));
        $family = $parentGroup !== ''
            ? ListingManagerFamily::forParent($parentGroup, (string) $draft->seller_sku)
            : ListingManagerFamily::forSku((string) $draft->seller_sku);
        $bySku = [];
        foreach ($family['children'] as $child) {
            $bySku[strtoupper((string) $child['sku'])] = $child;
        }

        $rows = [];
        foreach ($selected as $sku) {
            $child = $bySku[strtoupper($sku)] ?? [
                'sku' => $sku,
                'variation_label' => $sku,
            ];
            $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
            $price = (float) (LmpStdPrice::forSku($sku) ?? 0);
            $liveQty = ListingManagerAmazonHydrator::shopifyQuantity($sku, true);
            $qty = $liveQty ?? (int) ($hydrated['quantity'] ?? $draft->quantity ?? 0);
            $rows[] = [
                'sku' => $sku,
                'price' => $price,
                'quantity' => $qty,
                'variation_label' => (string) ($child['variation_label'] ?? ListingManagerFamily::variationLabel($sku, $parentGroup)),
                'variation_type' => (string) ($child['variation_type'] ?? ListingManagerFamily::variationType($sku)),
                'upc' => '',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function publishMode(array $details): string
    {
        return strtolower(trim((string) ($details['publish_mode'] ?? ''))) === 'variation'
            ? 'variation'
            : 'single';
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  list<string>  $skus
     */
    private function effectivePublishMode(array $details, array $skus): string
    {
        if (count($skus) < 2) {
            return 'single';
        }
        $explicit = strtolower(trim((string) ($details['publish_mode'] ?? '')));
        if ($explicit === 'single') {
            return 'single';
        }

        return 'variation';
    }

    /**
     * @param  array<string, mixed>  $details
     * @return list<string>
     */
    private function publishSkusForMode(ListingManagerChannelDraft $draft, array $details): array
    {
        $sku = trim((string) $draft->seller_sku);
        $parentGroup = ListingManagerFamily::normalizeParentKey((string) ($details['parent_group'] ?? ''));
        $family = $parentGroup !== ''
            ? ListingManagerFamily::forParent($parentGroup, $sku)
            : ListingManagerFamily::forSku($sku);
        $allowed = [];
        foreach ($family['skus'] as $familySku) {
            $familySku = trim((string) $familySku);
            if ($familySku === '' || ListingManagerFamily::isParentSku($familySku)) {
                continue;
            }
            $allowed[strtoupper($familySku)] = $familySku;
        }

        $isParent = ListingManagerFamily::isParentSku($sku);
        $explicit = strtolower(trim((string) ($details['publish_mode'] ?? '')));
        $useVariation = ($isParent && count($allowed) > 1)
            || $explicit === 'variation'
            || ($explicit === '' && count($allowed) > 1);

        if (! $useVariation) {
            if ($isParent) {
                return array_values($allowed);
            }

            return $sku !== '' ? [$sku] : [];
        }

        $selected = $details['variation_skus'] ?? [];
        if (! is_array($selected)) {
            $selected = [];
        }

        $out = [];
        $seen = [];
        foreach ($selected as $row) {
            $candidate = trim((string) $row);
            $key = strtoupper($candidate);
            if ($candidate === '' || ! isset($allowed[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $allowed[$key];
        }

        $currentKey = strtoupper($sku);
        if ($sku !== '' && isset($allowed[$currentKey]) && ! isset($seen[$currentKey])) {
            array_unshift($out, $allowed[$currentKey]);
        }

        if (count($out) < 2) {
            $out = array_values($allowed);
        }

        return $out !== [] ? $out : ($sku !== '' && ! $isParent ? [$sku] : []);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function categoryIdFromDetails(array $details): ?int
    {
        $raw = trim((string) ($details['primary_category_id'] ?? $details['category_uuid'] ?? $details['category_id'] ?? ''));
        if ($raw !== '' && preg_match('/^\d+$/', $raw) && (int) $raw > 0) {
            return (int) $raw;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function weightLbFromDetails(array $details): ?float
    {
        $lb = (float) ($details['package_weight_lb'] ?? 0);
        $oz = (float) ($details['package_weight_oz'] ?? 0);
        $total = $lb + ($oz / 16);
        if ($total > 0) {
            return round($total, 4);
        }

        return null;
    }

    /**
     * @param  list<string>  $skus
     */
    private function persistEbayMetrics(
        string $key,
        array $skus,
        string $itemId,
        string $title,
        mixed $price,
        mixed $qty
    ): void {
        if ($itemId === '') {
            return;
        }

        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $link = 'https://www.ebay.com/itm/'.$itemId;
            if (in_array($key, ['ebay2', 'ebaytwo'], true) && Schema::hasTable('ebay_2_metrics')) {
                Ebay2Metric::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'item_id' => $itemId,
                        'ebay_title' => $title,
                        'ebay_price' => $price,
                        'ebay_stock' => $qty,
                        'ebay_link' => $link,
                    ]
                );
            } elseif (in_array($key, ['ebay3', 'ebaythree'], true) && Schema::hasTable('ebay_3_metrics')) {
                Ebay3Metric::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'item_id' => $itemId,
                        'ebay_title' => $title,
                        'ebay_price' => $price,
                        'ebay_stock' => $qty,
                        'ebay_link' => $link,
                    ]
                );
            } elseif (in_array($key, ['ebay', 'ebay1', 'ebayone'], true) && Schema::hasTable('ebay_metrics')) {
                EbayMetric::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'item_id' => $itemId,
                        'ebay_title' => $title,
                        'ebay_price' => $price,
                        'ebay_stock' => $qty,
                        'ebay_link' => $link,
                    ]
                );
            }
        }
    }
}
