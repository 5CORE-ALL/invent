<?php

namespace App\Services\MarketplaceManager;

use App\Models\ListingManagerChannelDraft;
use App\Models\ProductMaster;
use App\Models\SheinMetric;
use App\Models\ShopifySku;
use App\Services\SheinApiService;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\ListingCountsEngine;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use App\Support\Marketplace\LmpStdPrice;
use App\Support\Marketplace\ListingManagerFamily;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Publish Missing L SKUs from the Shein listing page via publishOrEdit.
 */
class SheinListingPublishService
{
    public function __construct(private SheinApiService $api)
    {
    }

    /**
     * @return array{id: string, path: string, name: string}
     */
    public function suggestCategoryForSku(string $sku): array
    {
        return $this->resolveCategory($this->uniqueSkus([$sku]), null, null);
    }

    /**
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    public function publishSkus(
        array $skus,
        bool $expandSiblings = true,
        string $mode = 'variation',
        string $parentHint = '',
        ?int $categoryId = null,
        ?string $categoryName = null,
        ?float $weightLb = null
    ): array {
        $skus = $this->uniqueSkus($skus);
        if ($skus === []) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        if (! $this->api->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Shein is not connected. Set SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY, then try Publish again.',
            ];
        }

        $mode = strtolower(trim($mode)) === 'single' ? 'single' : 'variation';
        if ($expandSiblings && $mode === 'variation') {
            $publishSkus = $this->expandToPublishableSiblings($skus);
        } else {
            $publishSkus = $this->filterPublishable($skus);
        }
        if ($publishSkus === []) {
            return ['success' => false, 'message' => $this->publishBlockReason($skus)];
        }

        if ($mode === 'single' && count($publishSkus) > 1) {
            return $this->publishEachAsSingle($publishSkus, $parentHint, $categoryId, $categoryName, $weightLb);
        }

        $primarySku = $publishSkus[0];
        $product = $this->findProduct($primarySku);
        if (! $product) {
            return ['success' => false, 'message' => 'SKU not found in product master: '.$primarySku];
        }

        $hydrated = ListingManagerAmazonHydrator::hydrate($primarySku, false);
        $details = ListingManagerAmazonHydrator::detailsFromHydration($hydrated, [], 'shein');
        $title = $this->clipTitle($this->resolveTitle($product, $primarySku, $hydrated));
        if ($title === '') {
            return ['success' => false, 'message' => $primarySku.': '.\App\Support\Marketplace\VariationListingContent::titleGapMessage()];
        }

        $description = trim(strip_tags((string) ($details['description'] ?? $hydrated['description'] ?? '')));
        $description = strip_tags(\App\Support\Marketplace\VariationListingContent::preferDescription($product, $description));
        $variationBullets = \App\Support\Marketplace\VariationListingContent::bulletsFor($product);
        if ($variationBullets !== null) {
            $description = self::mergeBulletsIntoDescription($description, $variationBullets);
        }
        if ($description === '') {
            $description = $title;
        }
        if (mb_strlen($description) > 500) {
            $description = rtrim(mb_substr($description, 0, 500), " \t-–,.");
        }

        $images = $this->publicImages($details['images'] ?? $hydrated['images'] ?? [], $product, $primarySku);
        if ($images === []) {
            return [
                'success' => false,
                'message' => 'No public image URL for '.$primarySku.'. Add an https image on CP Master (or Image Master).',
            ];
        }

        $category = $this->resolveCategory($publishSkus, $categoryId, $categoryName);
        if ($category['id'] === '' || (int) ($category['product_type_id'] ?? 0) <= 0) {
            return [
                'success' => false,
                'message' => 'Shein category is required for '.$primarySku.'. Type a leaf category in the publish window, or list a sibling first so we can copy its category.',
            ];
        }

        $warehouseId = $this->api->listingWarehouseId();
        if ($warehouseId === null || $warehouseId === '') {
            return [
                'success' => false,
                'message' => 'Shein warehouse is missing. Set SHEIN_WAREHOUSE_CODE or confirm the seller account has a default warehouse.',
            ];
        }

        $brandCode = trim((string) ($category['brand_code'] ?? ''));
        if ($brandCode === '') {
            $brandCode = $this->api->listingBrandCode();
        }
        if ($brandCode === '') {
            return [
                'success' => false,
                'message' => 'Shein brand_code is missing. Set SHEIN_BRAND_CODE or confirm query-brand-list is authorized.',
            ];
        }

        $price = $this->resolvePrice($primarySku, $hydrated);
        if ($price === null || $price <= 0) {
            return ['success' => false, 'message' => 'Set Std Prc on LMP Overall for '.$primarySku.'.'];
        }

        $skuRows = $mode === 'variation' && count($publishSkus) > 1
            ? $publishSkus
            : [$primarySku];

        // Only the fields of this category are sent, and only with data the SKU really has (saved answers, Technical
        // Specifications, specs pushed earlier). A required field with no data is asked for BEFORE anything is sent
        // to Shein (images included): nothing is guessed.
        $template = $this->api->listingAttributeTemplate((int) $category['product_type_id']);
        [$productAttrs, $missingAttrs] = $this->resolveProductAttributes(
            $template['all'] ?? ($template['product'] ?? []),
            $primarySku,
            $skuRows,
            $this->knownConditionalTriggers((int) $category['product_type_id'])
        );
        [$saleChoices, $saleMissing] = $this->resolveSaleChoices($skuRows, $template['sale'] ?? []);
        $missingAttrs = array_merge($missingAttrs, $saleMissing);
        if ($missingAttrs !== []) {
            return $this->needsAttributesResult($missingAttrs, (string) ($category['path'] ?? $category['name'] ?? ''));
        }

        $this->api->resetImageErrors();
        $hostedImages = $this->api->uploadListingImages($images);
        if ($hostedImages === []) {
            return [
                'success' => false,
                'message' => 'Not published: Shein did not take the images for '.$primarySku.'.'.$this->imageErrorText(),
            ];
        }

        $weightGrams = $this->resolveWeightGrams($details, $hydrated, $weightLb);
        $dims = $this->resolveDimensionsCm($details, $hydrated);
        $subSite = trim((string) config('services.shein.sub_site', 'shein-us')) ?: 'shein-us';
        $currency = trim((string) config('services.shein.currency', 'USD')) ?: 'USD';

        $imageProblems = [];
        $skcList = $this->buildSkcList(
            $skuRows,
            $hostedImages,
            $warehouseId,
            $weightGrams,
            $dims,
            $subSite,
            $currency,
            $template['sale'] ?? [],
            $saleChoices,
            $imageProblems
        );
        if ($imageProblems !== []) {
            return [
                'success' => false,
                'message' => 'Not published: Shein did not take the images for '.implode(', ', $imageProblems).'. Nothing was sent, so no listing without pictures is created.'.$this->imageErrorText(),
            ];
        }
        if ($skcList === []) {
            return [
                'success' => false,
                'message' => 'Could not build Shein SKU rows for '.$primarySku.'. Check Std Prc on LMP Overall for the SKUs in this group.',
            ];
        }

        // Shein's "Merchant item number" (SPU-level seller code): the variation group for a
        // multi-SKU listing, otherwise the SKU itself. Required or publishOrEdit returns
        // "basic_info/supplier_code: Merchant item number cannot be empty".
        $supplierCode = trim($parentHint);
        if ($supplierCode === '' && count($skuRows) > 1) {
            $supplierCode = trim((string) ($product->parent ?? ''));
        }
        if ($supplierCode === '' || stripos($supplierCode, 'PARENT') === 0) {
            $supplierCode = $primarySku;
        }

        $existingSpu = $this->existingSpuName($primarySku);
        if ($existingSpu !== '') {
            // The product is already on Shein: this is an edit, so every SKC / SKU must carry its live identifiers
            // (otherwise Shein sees new rows with the same seller SKU: "Duplicate seller SKU"), and the sale attribute
            // must be the one the live product has (a launched product cannot get a new default sale attribute).
            $skcList = $this->alignWithLiveListing($skcList);
        }
        $payload = [
            'brand_code' => $brandCode,
            'category_id' => (int) $category['id'],
            'edit_type' => $existingSpu !== '' ? 1 : 0,
            'product_type_id' => (int) $category['product_type_id'],
            'supplier_code' => mb_substr($supplierCode, 0, 50),
            'suit_flag' => 0,
            'source_system' => 'openapi',
            'multi_language_name_list' => [['language' => 'en', 'name' => $title]],
            'multi_language_desc_list' => [['language' => 'en', 'name' => $description]],
            'site_list' => [[
                'main_site' => 'shein',
                'sub_site_list' => [$subSite],
            ]],
            'skc_list' => $skcList,
        ];
        if ($existingSpu !== '') {
            $payload['spu_name'] = $existingSpu;
        }
        if ($productAttrs !== []) {
            $payload['product_attribute_list'] = $productAttrs;
        }

        Log::info('Shein listing publish: publishOrEdit', [
            'sku' => $primarySku,
            'mode' => $mode,
            'category_id' => $category['id'],
            'product_type_id' => $category['product_type_id'],
            'image_count' => count($hostedImages),
            'sku_count' => count($skuRows),
        ]);

        $result = $this->api->publishOrEditProduct($payload);
        if (empty($result['success'])) {
            $fail = [
                'success' => false,
                'message' => $result['message'] ?? 'Shein rejected publishOrEdit.',
            ];
            // "Because X selected Y, Z is required": ask for Z instead of guessing it.
            $sent = [];
            foreach ($productAttrs as $row) {
                $sent[(int) ($row['attribute_id'] ?? 0)] = true;
            }
            $asks = $this->promptsFromValidation((array) ($result['validation'] ?? []), $template, $primarySku, $sent);
            if ($asks !== []) {
                $fail = $this->needsAttributesResult($asks, (string) ($category['path'] ?? $category['name'] ?? ''), (string) $fail['message']);
            }

            return $fail;
        }

        $spu = trim((string) ($result['spu_name'] ?? ''));
        $skuCode = trim((string) ($result['sku_code'] ?? ''));
        $this->persistListed($skuRows, $spu, $skuCode, $price, $title, $category['path'] ?? '');
        $this->forgetListingCaches();

        return [
            'success' => true,
            'message' => ($result['message'] ?? ('Published '.$primarySku.' to Shein.'))
                .($this->liveWasOffShelf ? ' This product was in the Delisted tab: it was updated and sent back on sale. If it still shows as delisted after Shein\'s review, use Relist in Seller Hub.' : ''),
            'goods_id' => $spu !== '' ? $spu : ($skuCode !== '' ? $skuCode : null),
            'sku_id' => $skuCode !== '' ? $skuCode : null,
            'skus' => $skuRows,
        ];
    }

    /**
     * Edit title / description / images of a SKU that is already on Shein.
     *
     * Shein has no field-level update call: content changes go through publishOrEdit with
     * edit_type=1 and the live spu_name / skc_name / sku_code, so the rest of the product
     * (category, price, stock, attributes) is re-sent from the live full-detail row.
     *
     * @param  array{title?: string, description?: string, bullets?: list<string>, images?: list<string>}  $changes
     * @return array{success: bool, message: string, spu_name?: string, sku_code?: string}
     */
    public function editListedSku(string $sku, array $changes): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        if (! $this->api->isConfigured()) {
            return ['success' => false, 'message' => 'Shein is not connected. Set SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY.'];
        }

        $skuCode = trim($this->api->resolveSheinSkuCode($sku));
        $metric = null;
        try {
            if (Schema::hasTable('shein_metrics')) {
                $metric = SheinMetric::query()->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->first();
                if ($skuCode === '') {
                    $skuCode = trim((string) ($metric?->shein_sku_code ?? ''));
                }
            }
        } catch (\Throwable) {
            $metric = null;
        }
        if ($skuCode === '') {
            return ['success' => false, 'message' => 'This SKU has no Shein skuCode locally; sync Shein listings first.'];
        }

        $raw = [];
        try {
            $details = $this->api->getProductDetails($skuCode);
            $raw = is_array($details['raw_data'] ?? null) ? $details['raw_data'] : (is_array($details) ? $details : []);
        } catch (\Throwable $e) {
            Log::warning('Shein edit: full-detail lookup failed', ['sku' => $sku, 'sku_code' => $skuCode, 'error' => $e->getMessage()]);
        }
        if ($raw === [] && $metric && is_array($metric->raw_data ?? null)) {
            $raw = $metric->raw_data;
        }

        $spu = $this->rawString($raw, ['spuName', 'spu_name', 'spuCode', 'spu_code']);
        if ($spu === '') {
            $spu = trim((string) ($metric?->spu_name ?? ''));
        }
        if ($spu === '') {
            return ['success' => false, 'message' => 'Shein SPU for '.$sku.' is unknown, so the product cannot be edited through the API. Sync Shein listings first.'];
        }
        $skcName = $this->rawString($raw, ['skcName', 'skc_name', 'skc']);
        $supplierSku = $this->rawString($raw, ['sellerSku', 'seller_sku', 'supplierSku', 'supplier_sku', 'productNumber']) ?: $sku;
        $supplierCode = $this->rawString($raw, ['supplierCode', 'supplier_code', 'merchantItemNo']) ?: $supplierSku;

        $product = $this->findProduct($sku);
        $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
        $details = ListingManagerAmazonHydrator::detailsFromHydration($hydrated, [], 'shein');

        // Category / brand / product type: live row first, then whatever the create path would pick.
        $categoryId = (int) $this->rawString($raw, ['categoryId', 'category_id', 'productCategoryId', 'product_category_id']);
        $productTypeId = (int) $this->rawString($raw, ['productTypeId', 'product_type_id']);
        $brandCode = $this->rawString($raw, ['brandCode', 'brand_code']);
        if ($categoryId <= 0 || $productTypeId <= 0) {
            $resolved = $this->resolveCategory([$sku], $categoryId > 0 ? $categoryId : null, null);
            if ($categoryId <= 0 && $resolved['id'] !== '') {
                $categoryId = (int) $resolved['id'];
            }
            if ($productTypeId <= 0) {
                $productTypeId = (int) ($resolved['product_type_id'] ?? 0);
                if ($productTypeId <= 0 && $categoryId > 0) {
                    $leaf = $this->api->findListingCategory($categoryId);
                    $productTypeId = (int) ($leaf['product_type_id'] ?? 0);
                }
            }
            if ($brandCode === '') {
                $brandCode = trim((string) ($resolved['brand_code'] ?? ''));
            }
        }
        if ($brandCode === '') {
            $brandCode = $this->api->listingBrandCode();
        }
        if ($categoryId <= 0 || $productTypeId <= 0) {
            return ['success' => false, 'message' => 'Shein did not return the category of '.$sku.' (needed for an edit). Open the product in Seller Hub to change its content.'];
        }
        if ($brandCode === '') {
            return ['success' => false, 'message' => 'Shein brand_code is missing. Set SHEIN_BRAND_CODE or confirm query-brand-list is authorized.'];
        }

        $warehouseId = $this->api->listingWarehouseId();
        if ($warehouseId === null || $warehouseId === '') {
            return ['success' => false, 'message' => 'Shein warehouse is missing. Set SHEIN_WAREHOUSE_CODE or confirm the seller account has a default warehouse.'];
        }

        // Title / description: requested change, else the live text.
        $title = trim((string) ($changes['title'] ?? ''));
        if ($title === '') {
            $title = $this->rawString($raw, ['productName', 'product_name']) ?: trim((string) ($metric?->product_name ?? ''));
        }
        if ($title === '' && $product) {
            $title = $this->resolveTitle($product, $sku, $hydrated);
        }
        $title = $this->clipTitle($title);
        if ($title === '') {
            return ['success' => false, 'message' => 'Shein title for '.$sku.' is empty.'];
        }

        $liveDescription = $this->rawString($raw, ['productDesc', 'product_desc', 'description']) ?: trim((string) ($metric?->description ?? ''));
        $description = array_key_exists('description', $changes)
            ? self::sheinDescriptionText((string) $changes['description'])
            : $liveDescription;
        if (! empty($changes['bullets']) && is_array($changes['bullets'])) {
            $description = self::mergeBulletsIntoDescription($description, $changes['bullets']);
        } elseif (array_key_exists('description', $changes)) {
            $keep = self::bulletsFromDescription($liveDescription);
            if ($keep !== [] && self::bulletsFromDescription($description) === []) {
                $description = self::mergeBulletsIntoDescription($description, $keep);
            }
        }
        $description = trim($description) !== '' ? trim($description) : $title;
        if (mb_strlen($description) > 5000) {
            $description = rtrim(mb_substr($description, 0, 5000), " \t-–,.");
        }

        // Images: new list is re-hosted on Shein's CDN; otherwise re-send the live gallery as-is.
        $hostedImages = [];
        if (! empty($changes['images']) && is_array($changes['images'])) {
            $wanted = array_values(array_filter(array_map('trim', $changes['images']), fn ($u) => preg_match('#^https?://#i', $u)));
            $hostedImages = $wanted === [] ? [] : $this->api->uploadListingImages(array_slice($wanted, 0, 12));
            if ($hostedImages === []) {
                return ['success' => false, 'message' => 'Shein image upload failed for '.$sku.'. Images must be public https URLs.'];
            }
        } else {
            $hostedImages = $this->liveImageInfoList($raw);
            if ($hostedImages === [] && $product) {
                $fallback = $this->publicImages($details['images'] ?? $hydrated['images'] ?? [], $product, $sku);
                $hostedImages = $fallback === [] ? [] : $this->api->uploadListingImages($fallback);
            }
            if ($hostedImages === []) {
                return ['success' => false, 'message' => 'Shein returned no images for '.$sku.' and none are available locally; an edit must include at least one image.'];
            }
        }

        // Price / stock: keep what Shein has; fall back to our local values.
        $currency = trim((string) config('services.shein.currency', 'USD')) ?: 'USD';
        $subSite = trim((string) config('services.shein.sub_site', 'shein-us')) ?: 'shein-us';
        $priceRow = is_array($raw['currentPrices'][0] ?? null) ? $raw['currentPrices'][0] : [];
        $salePrice = (float) ($priceRow['salePrice'] ?? $priceRow['specialPrice'] ?? 0);
        $shopPrice = (float) ($priceRow['shopPrice'] ?? $priceRow['suggestedRetailPrice'] ?? 0);
        if (! empty($priceRow['currency']) && is_string($priceRow['currency'])) {
            $currency = strtoupper(trim($priceRow['currency'])) ?: $currency;
        }
        if ($salePrice <= 0 && $shopPrice <= 0) {
            $salePrice = (float) ($this->resolvePrice($sku, $hydrated) ?? 0);
        }
        if ($salePrice <= 0 && $shopPrice <= 0) {
            return ['success' => false, 'message' => 'Set Std Prc on LMP Overall for '.$sku.'.'];
        }
        $basePrice = $shopPrice > 0 ? $shopPrice : $salePrice;
        $priceInfo = ['base_price' => round($basePrice, 2), 'currency' => $currency, 'sub_site' => $subSite];
        if ($salePrice > 0 && $shopPrice > 0 && $salePrice < $shopPrice) {
            $priceInfo['special_price'] = round($salePrice, 2);
        }
        $qty = isset($raw['goodsInventory']['inventoryQuantity']) && is_numeric($raw['goodsInventory']['inventoryQuantity'])
            ? max(0, (int) $raw['goodsInventory']['inventoryQuantity'])
            : $this->resolveQuantity($sku, $hydrated);

        $weightGrams = $this->resolveWeightGrams($details, $hydrated, null);
        $dims = $this->resolveDimensionsCm($details, $hydrated);
        $template = $this->api->listingAttributeTemplate($productTypeId);

        $skuPayload = [
            'sku_code' => $skuCode,
            'supplier_sku' => $supplierSku,
            'height' => $dims['height'],
            'length' => $dims['length'],
            'width' => $dims['width'],
            'weight' => (string) $weightGrams,
            'mall_state' => 1,
            'stop_purchase' => 1,
            'stock_info_list' => [[
                'inventory_num' => $qty,
                'supplier_warehouse_id' => $warehouseId,
            ]],
            'price_info_list' => [$priceInfo],
        ];
        $skc = [
            'image_info' => ['image_info_list' => $hostedImages],
            'sku_list' => [$skuPayload],
        ];
        if ($skcName !== '') {
            $skc['skc_name'] = $skcName;
        }
        $liveSale = $this->liveSaleAttribute($raw);
        if ($liveSale !== null) {
            $skc['sale_attribute'] = $liveSale;
        } else {
            $mainSale = $this->pickSaleAttribute($template['sale'] ?? [], true);
            $mainValues = $this->attributeValues($mainSale);
            if ($mainSale && $mainValues !== []) {
                $skc['sale_attribute'] = [
                    'attribute_id' => (int) ($mainSale['attribute_id'] ?? $mainSale['attributeId'] ?? 0),
                    'attribute_value_id' => (int) ($mainValues[0]['id'] ?? 0),
                ];
            }
        }

        $payload = [
            'brand_code' => $brandCode,
            'category_id' => $categoryId,
            'edit_type' => 1,
            'product_type_id' => $productTypeId,
            'spu_name' => $spu,
            'supplier_code' => mb_substr($supplierCode, 0, 50),
            'suit_flag' => 0,
            'source_system' => 'openapi',
            'multi_language_name_list' => [['language' => 'en', 'name' => $title]],
            'multi_language_desc_list' => [['language' => 'en', 'name' => $description, 'description' => $description]],
            'site_list' => [[
                'main_site' => 'shein',
                'sub_site_list' => [$subSite],
            ]],
            'skc_list' => [$skc],
        ];

        Log::info('Shein listing edit: publishOrEdit', [
            'sku' => $sku,
            'spu' => $spu,
            'sku_code' => $skuCode,
            'skc_name' => $skcName,
            'changes' => array_keys($changes),
            'image_count' => count($hostedImages),
        ]);

        [$result, $attributeNotes] = $this->submitEdit(
            $payload,
            $raw,
            $template['product'] ?? [],
            $supplierSku !== '' ? $supplierSku : $sku,
            $productTypeId
        );
        if (empty($result['success'])) {
            $message = (string) ($result['message'] ?? 'Shein rejected the edit.');
            if ($attributeNotes !== []) {
                $message .= ' Attribute changes tried: '.implode('; ', $attributeNotes).'.';
            }
            if (self::conditionalTriggers((array) ($result['validation'] ?? [])) !== []) {
                $message .= ' Fix the listed attribute in Seller Hub (Product List → Edit → Product Attributes), then push again.';
            }

            return ['success' => false, 'message' => $message];
        }

        if ($metric) {
            try {
                $metric->product_name = $title;
                if (Schema::hasColumn('shein_metrics', 'description')) {
                    $metric->description = $description;
                }
                if (! empty($changes['images'][0]) && Schema::hasColumn('shein_metrics', 'image_url')) {
                    $metric->image_url = (string) $changes['images'][0];
                }
                $metric->save();
            } catch (\Throwable) {
                // local mirror only
            }
        }
        $this->forgetListingCaches();

        $what = [];
        if (isset($changes['title'])) {
            $what[] = 'title';
        }
        if (! empty($changes['bullets'])) {
            $what[] = 'bullet points (written into the description)';
        }
        if (array_key_exists('description', $changes)) {
            $what[] = 'description';
        }
        if (! empty($changes['images'])) {
            $what[] = 'images';
        }

        return [
            'success' => true,
            'message' => 'Shein accepted the '.($what !== [] ? implode(', ', $what) : 'content').' update for SPU '.$spu
                .'. Shein reviews edits before they show on the listing.'
                .($attributeNotes !== [] ? ' To pass Shein validation the edit also changed product attributes: '.implode('; ', $attributeNotes).'.' : '')
                .(! empty($result['notices']) ? ' Shein note: '.implode(' | ', (array) $result['notices']) : ''),
            'spu_name' => $spu,
            'sku_code' => $skuCode,
        ];
    }

    /** Shein descriptions are text with <br> line breaks; flatten editor HTML to that. */
    public static function sheinDescriptionText(string $html): string
    {
        $text = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $text = preg_replace('#</(p|div|li|h[1-6]|tr)>#i', "\n", $text) ?? $text;
        $text = preg_replace('#<li[^>]*>#i', '• ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/[ \t]*\n[ \t]*/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim(str_replace("\n", '<br>', trim($text)));
    }

    /**
     * Shein has no bullet field: bullets sit as "• …" lines at the top of the description and
     * replace an earlier bullet block.
     *
     * @param  list<string>  $lines
     */
    public static function mergeBulletsIntoDescription(string $description, array $lines): string
    {
        $rest = self::stripBulletLines($description);
        $lines = array_values(array_filter(array_map(
            static fn ($l) => trim(ltrim(trim(html_entity_decode(strip_tags((string) $l), ENT_QUOTES, 'UTF-8')), "•-* ")),
            $lines
        ), static fn ($l) => $l !== ''));
        if ($lines === []) {
            return $rest;
        }
        $block = implode('<br>', array_map(static fn ($l) => '• '.$l, $lines));

        return $rest !== '' ? $block.'<br><br>'.$rest : $block;
    }

    /** @return list<string> */
    public static function bulletsFromDescription(string $description): array
    {
        $out = [];
        foreach (self::descriptionLines($description) as $line) {
            if (! str_starts_with($line, '• ')) {
                break;
            }
            $out[] = trim(mb_substr($line, 2));
        }

        return array_values(array_filter($out, static fn ($l) => $l !== ''));
    }

    private static function stripBulletLines(string $description): string
    {
        $lines = self::descriptionLines($description);
        while ($lines !== [] && (str_starts_with($lines[0], '• ') || trim($lines[0]) === '')) {
            array_shift($lines);
        }

        return implode('<br>', $lines);
    }

    /** @return list<string> */
    private static function descriptionLines(string $description): array
    {
        $text = preg_replace('#<br\s*/?>#i', "\n", $description) ?? $description;
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return array_map('trim', explode("\n", trim($text)));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $keys
     */
    private function rawString(array $raw, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($raw[$key]) && ! is_array($raw[$key])) {
                $value = trim((string) $raw[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }
        foreach (['skcList', 'skc_list', 'skuList', 'sku_list', 'skuInfo', 'spuInfo', 'productInfo'] as $nested) {
            $node = $raw[$nested] ?? null;
            if (is_array($node)) {
                $node = isset($node[0]) && is_array($node[0]) ? $node[0] : $node;
                $hit = $this->rawString($node, $keys);
                if ($hit !== '') {
                    return $hit;
                }
            }
        }

        return '';
    }

    /**
     * Live gallery from full-detail imageList → publishOrEdit image_info_list.
     *
     * @param  array<string, mixed>  $raw
     * @return list<array{image_sort: int, image_type: string, image_url: string}>
     */
    private function liveImageInfoList(array $raw): array
    {
        $list = $raw['imageList'] ?? $raw['image_list'] ?? $raw['imageInfoList'] ?? [];
        if (! is_array($list)) {
            return [];
        }
        // Every image keeps the type Shein has it under (main 1, detail 2, square / colour-block / SKU images ...): an edit
        // must not turn them into detail images, which would drop the SKU image of the product.
        $byType = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $url = trim((string) ($row['imageUrl'] ?? $row['image_url'] ?? $row['url'] ?? ''));
            if ($url === '' || ! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $raw = strtoupper(trim((string) ($row['imageType'] ?? $row['image_type'] ?? '')));
            // Shein answers with names (MAIN / DETAIL / SQUARE); publishOrEdit takes numbers. Only main (1) is mapped: the
            // square copy Shein makes of the main image goes back as a detail image, as it always did.
            if (ctype_digit($raw) && (int) $raw > 0) {
                $type = (int) $raw;
            } else {
                $type = $raw === 'MAIN' ? 1 : 2;
            }
            $byType[$type][$url] = $url;
        }
        if ($byType === []) {
            return [];
        }
        // A product always has a main image: when none is marked, the first detail image becomes it.
        if (! isset($byType[1]) && isset($byType[2])) {
            $first = array_key_first($byType[2]);
            $byType[1] = [$first => $first];
            unset($byType[2][$first]);
            if ($byType[2] === []) {
                unset($byType[2]);
            }
        }
        ksort($byType);
        $out = [];
        foreach ($byType as $type => $urls) {
            $sort = 1;
            foreach ($urls as $url) {
                $out[] = ['image_sort' => $sort++, 'image_type' => (string) $type, 'image_url' => $url];
            }
        }
        if (count($out) === 1) {
            $out[] = ['image_sort' => 2, 'image_type' => '2', 'image_url' => $out[0]['image_url']];
        }

        return $out;
    }

    /**
     * For a SKU that is already on Shein: put its live skc_name / sku_code on the rows we send and use the live sale
     * attribute (or none when the live product has none).
     *
     * @param  list<array<string, mixed>>  $skcList
     * @return list<array<string, mixed>>
     */
    private function alignWithLiveListing(array $skcList): array
    {
        $this->liveWasOffShelf = false;
        $liveAny = false;
        $liveSale = false;
        foreach ($skcList as $i => $skc) {
            $supplierSku = trim((string) ($skc['sku_list'][0]['supplier_sku'] ?? ''));
            if ($supplierSku === '') {
                continue;
            }
            try {
                $skuCode = trim($this->api->resolveSheinSkuCode($supplierSku));
                if ($skuCode === '' && Schema::hasTable('shein_metrics')) {
                    $skuCode = trim((string) SheinMetric::query()->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($supplierSku)])->value('shein_sku_code'));
                }
                if ($skuCode === '') {
                    continue;
                }
                $details = $this->api->getProductDetails($skuCode);
                $raw = is_array($details['raw_data'] ?? null) ? $details['raw_data'] : (is_array($details) ? $details : []);
            } catch (\Throwable $e) {
                Log::warning('Shein publish: live listing lookup failed', ['sku' => $supplierSku, 'error' => $e->getMessage()]);

                continue;
            }
            if ($raw === []) {
                continue;
            }
            $liveAny = true;
            $shelves = $raw['shelfDetails'] ?? null;
            if (is_array($shelves) && $shelves !== []) {
                $on = false;
                foreach ($shelves as $shelf) {
                    if (is_array($shelf) && filter_var($shelf['isOnShelf'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        $on = true;
                    }
                }
                $this->liveWasOffShelf = $this->liveWasOffShelf || ! $on;
            }
            $skcList[$i]['sku_list'][0]['sku_code'] = $skuCode;
            $skcName = $this->rawString($raw, ['skcName', 'skc_name', 'skc']);
            if ($skcName !== '') {
                $skcList[$i]['skc_name'] = $skcName;
            }
            $sale = $this->liveSaleAttribute($raw);
            if ($sale !== null) {
                $liveSale = true;
                $skcList[$i]['sale_attribute'] = $sale;
            } else {
                unset($skcList[$i]['sale_attribute']);
            }
        }
        if ($liveAny && ! $liveSale) {
            // The live product has no sale attribute: none may be added on edit, for new SKCs of the group either.
            foreach ($skcList as $i => $skc) {
                unset($skcList[$i]['sale_attribute'], $skcList[$i]['sku_list'][0]['sale_attribute_list']);
            }
        }

        return array_values($skcList);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{attribute_id: int, attribute_value_id: int}|null
     */
    private function liveSaleAttribute(array $raw): ?array
    {
        foreach (['saleAttribute', 'sale_attribute', 'saleAttr'] as $key) {
            $node = $raw[$key] ?? null;
            if (is_array($node) && isset($node[0]) && is_array($node[0])) {
                $node = $node[0];
            }
            if (is_array($node)) {
                $id = (int) ($node['attributeId'] ?? $node['attribute_id'] ?? 0);
                $valueId = (int) ($node['attributeValueId'] ?? $node['attribute_value_id'] ?? 0);
                if ($id > 0 && $valueId > 0) {
                    return ['attribute_id' => $id, 'attribute_value_id' => $valueId];
                }
            }
        }
        foreach (['saleAttributeList', 'sale_attribute_list', 'skcList', 'skc_list'] as $key) {
            $list = $raw[$key] ?? null;
            if (! is_array($list)) {
                continue;
            }
            foreach ($list as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $hit = $this->liveSaleAttribute($row);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

    /**
     * Shein re-validates the whole attribute list on every publishOrEdit. The live attributes are
     * re-sent as they are; when Shein answers "Because X selected Y, Z is required", value Y is
     * swapped for another allowed value of X (or dropped when X is optional) and the edit retried.
     * Without readable live attributes the first try omits the list, then falls back to the
     * category template.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $raw
     * @param  list<array<string, mixed>>  $templateAttrs
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function submitEdit(array $payload, array $raw, array $templateAttrs, string $extraFallback, int $productTypeId): array
    {
        $names = [];
        $live = $this->liveProductAttributes($raw, $names);
        $avoid = $this->knownConditionalTriggers($productTypeId);
        $useTemplate = false;
        $result = [];
        $notes = [];
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $notes = [];
            $attrs = [];
            if ($live !== []) {
                [$attrs, $notes] = $this->editAttributeList($live, $templateAttrs, $avoid, $names, $extraFallback);
            } elseif ($useTemplate) {
                $attrs = $this->productAttributePayload($templateAttrs, $extraFallback, $avoid);
                if ($attrs !== []) {
                    $notes[] = 'required attributes re-sent with default values from Shein\'s category template (check them in Seller Hub)';
                }
            }
            $body = $payload;
            if ($attrs !== []) {
                $body['product_attribute_list'] = $attrs;
            }

            $result = $this->api->publishOrEditProduct($body);
            if (! empty($result['success'])) {
                break;
            }

            $validation = array_map('strval', (array) ($result['validation'] ?? []));
            $retry = false;
            foreach (self::conditionalTriggers($validation) as $t) {
                $names[$t['attribute_id']] = $t['attribute_name'];
                $names[$t['attribute_id'].':'.$t['value_id']] = $t['value_name'];
                if (! in_array($t['value_id'], $avoid[$t['attribute_id']] ?? [], true)) {
                    $avoid[$t['attribute_id']][] = $t['value_id'];
                    $retry = true;
                }
            }
            if ($retry) {
                $this->rememberConditionalTriggers($productTypeId, $avoid);
            }
            if ($live === [] && ! $useTemplate && self::mentionsAttributes($validation)) {
                $useTemplate = true;
                $retry = true;
            }
            if (! $retry) {
                break;
            }
            Log::info('Shein listing edit: retrying with adjusted attributes', [
                'spu' => $payload['spu_name'] ?? null,
                'attempt' => $attempt + 1,
                'avoid' => $avoid,
                'validation' => $validation,
            ]);
        }

        return [$result, $notes];
    }

    /**
     * Product attributes currently on the Shein listing (full-detail), in publishOrEdit shape.
     * Sale attributes (SKC/SKU level) are skipped.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<int|string, string>  $names  filled with attribute / value names when Shein returns them
     * @return list<array{attribute_id: int, attribute_value_id?: int, attribute_extra_value?: string}>
     */
    private function liveProductAttributes(array $raw, array &$names): array
    {
        $nodes = [$raw];
        foreach (['spuInfo', 'spu_info', 'productInfo', 'product_info'] as $key) {
            if (is_array($raw[$key] ?? null)) {
                $nodes[] = $raw[$key];
            }
        }
        $out = [];
        foreach ($nodes as $node) {
            foreach ($node as $key => $list) {
                if (! is_string($key) || ! is_array($list) || ! preg_match('/attr/i', $key) || preg_match('/sale|skc|sku/i', $key)) {
                    continue;
                }
                foreach ($list as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $aid = (int) ($row['attributeId'] ?? $row['attribute_id'] ?? 0);
                    $vid = (int) ($row['attributeValueId'] ?? $row['attribute_value_id'] ?? 0);
                    $extra = trim((string) ($row['attributeExtraValue'] ?? $row['attribute_extra_value'] ?? ''));
                    if ($aid <= 0 || ($vid <= 0 && $extra === '')) {
                        continue;
                    }
                    $entry = ['attribute_id' => $aid];
                    if ($vid > 0) {
                        $entry['attribute_value_id'] = $vid;
                    }
                    if ($extra !== '') {
                        $entry['attribute_extra_value'] = $extra;
                    }
                    $out[$aid.':'.$vid.':'.$extra] = $entry;

                    $attrName = trim((string) ($row['attributeName'] ?? $row['attribute_name'] ?? $row['attributeNameEn'] ?? ''));
                    $valueName = trim((string) ($row['attributeValueName'] ?? $row['attribute_value_name'] ?? $row['attributeValue'] ?? $row['attribute_value'] ?? ''));
                    if ($attrName !== '') {
                        $names[$aid] = $attrName;
                    }
                    if ($vid > 0 && $valueName !== '') {
                        $names[$aid.':'.$vid] = $valueName;
                    }
                }
            }
        }

        return array_values($out);
    }

    /**
     * Live attributes minus values known to trigger extra required attributes. A removed value
     * is replaced by another allowed one only when the template marks the attribute required.
     *
     * @param  list<array{attribute_id: int, attribute_value_id?: int, attribute_extra_value?: string}>  $live
     * @param  list<array<string, mixed>>  $templateAttrs
     * @param  array<int, list<int>>  $avoid
     * @param  array<int|string, string>  $names
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function editAttributeList(array $live, array $templateAttrs, array $avoid, array $names, string $extraFallback): array
    {
        $tplById = [];
        foreach ($templateAttrs as $attr) {
            if (is_array($attr)) {
                $id = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
                if ($id > 0) {
                    $tplById[$id] = $attr;
                }
            }
        }

        $out = [];
        $removed = [];
        foreach ($live as $row) {
            $aid = (int) $row['attribute_id'];
            $vid = (int) ($row['attribute_value_id'] ?? 0);
            if ($vid > 0 && in_array($vid, $avoid[$aid] ?? [], true)) {
                $removed[$aid][] = $vid;
                continue;
            }
            $out[] = $row;
        }
        $present = array_fill_keys(array_map(static fn ($r) => (int) $r['attribute_id'], $out), true);

        $notes = [];
        foreach ($removed as $aid => $vids) {
            $tpl = $tplById[$aid] ?? null;
            $attrName = $names[$aid] ?? $this->attributeLabel($tpl) ?: 'attribute '.$aid;
            $old = implode(', ', array_map(
                fn ($v) => ($names[$aid.':'.$v] ?? $this->templateValueName($tpl, $v)) ?: (string) $v,
                $vids
            ));
            if (isset($present[$aid])) {
                $notes[] = $attrName.': removed '.$old;
                continue;
            }
            $required = $tpl !== null && (int) ($tpl['attribute_status'] ?? $tpl['attributeStatus'] ?? 0) === 3;
            $pick = $required ? $this->pickAttributeValue($tpl, $avoid[$aid] ?? []) : null;
            if ($pick !== null) {
                $out[] = ['attribute_id' => $aid, 'attribute_value_id' => $pick['id']];
                $present[$aid] = true;
                $notes[] = $attrName.': '.$old.' → '.($pick['name'] !== '' ? $pick['name'] : (string) $pick['id']);
            } else {
                $notes[] = $attrName.': removed '.$old;
            }
        }

        foreach ($tplById as $aid => $tpl) {
            if (isset($present[$aid]) || (int) ($tpl['attribute_status'] ?? $tpl['attributeStatus'] ?? 0) !== 3) {
                continue;
            }
            foreach ($this->productAttributePayload([$tpl], $extraFallback, $avoid) as $row) {
                $out[] = $row;
                $value = isset($row['attribute_value_id'])
                    ? $this->templateValueName($tpl, (int) $row['attribute_value_id'])
                    : (string) ($row['attribute_extra_value'] ?? '');
                $notes[] = ($this->attributeLabel($tpl) ?: 'attribute '.$aid).' (required, was empty): set to '.$value;
            }
        }

        return [$out, $notes];
    }

    /**
     * "Because Product Features(1000616) selected WiFi Function(1006919), Maximum Rated Power(W)(1002330) is required"
     *
     * @param  list<string>  $validation
     * @return list<array{attribute_id: int, attribute_name: string, value_id: int, value_name: string}>
     */
    public static function conditionalTriggers(array $validation): array
    {
        $out = [];
        foreach ($validation as $line) {
            if (! preg_match_all('/Because\s+(.+?)\((\d+)\)\s+selected\s+(.+?)\((\d+)\)\s*[,，]/iu', (string) $line, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as $hit) {
                $aid = (int) $hit[2];
                $vid = (int) $hit[4];
                $out[$aid.':'.$vid] = [
                    'attribute_id' => $aid,
                    'attribute_name' => trim($hit[1]),
                    'value_id' => $vid,
                    'value_name' => trim($hit[3]),
                ];
            }
        }

        return array_values($out);
    }

    /** @param  list<string>  $validation */
    private static function mentionsAttributes(array $validation): bool
    {
        foreach ($validation as $line) {
            if (stripos((string) $line, 'attribute') !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, list<int>> */
    private function knownConditionalTriggers(int $productTypeId): array
    {
        if ($productTypeId <= 0) {
            return [];
        }
        try {
            $cached = Cache::get('shein_attr_triggers:'.$productTypeId);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach (is_array($cached) ? $cached : [] as $aid => $vids) {
            if ((int) $aid > 0 && is_array($vids)) {
                $out[(int) $aid] = array_values(array_unique(array_map('intval', $vids)));
            }
        }

        return $out;
    }

    /** @param  array<int, list<int>>  $avoid */
    private function rememberConditionalTriggers(int $productTypeId, array $avoid): void
    {
        if ($productTypeId <= 0) {
            return;
        }
        try {
            Cache::put('shein_attr_triggers:'.$productTypeId, $avoid, now()->addDays(30));
        } catch (\Throwable) {
        }
    }

    /**
     * An allowed value that is not known to trigger extra required attributes, preferring
     * neutral answers ("None", "Not Applicable", "No", "Other") over the first option.
     *
     * @param  array<string, mixed>  $attr
     * @param  list<int>  $avoidIds
     * @return array{id: int, name: string}|null
     */
    private function pickAttributeValue(array $attr, array $avoidIds = []): ?array
    {
        $values = array_values(array_filter(
            $this->attributeValues($attr),
            static fn ($v) => ! in_array($v['id'], $avoidIds, true)
        ));
        if ($values === []) {
            return null;
        }
        foreach (['none', 'not applicable', 'n/a', 'no', 'other', 'others'] as $want) {
            foreach ($values as $v) {
                if (mb_strtolower(trim($v['name'])) === $want) {
                    return $v;
                }
            }
        }

        return $values[0];
    }

    /** @param  array<string, mixed>|null  $attr */
    private function attributeLabel(?array $attr): string
    {
        if (! is_array($attr)) {
            return '';
        }

        foreach (['attribute_name_en', 'attributeNameEn', 'attribute_name', 'attributeName', 'name', 'attribute_label_name', 'attributeLabelName'] as $key) {
            $v = $attr[$key] ?? null;
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        }
        // Names sent as a per-language list: prefer English, then whatever language is there.
        foreach ($attr as $key => $list) {
            if (! is_string($key) || ! is_array($list) || ! preg_match('/name/i', $key) || preg_match('/value/i', $key)) {
                continue;
            }
            $text = $this->multiLanguageText($list);
            if ($text !== '') {
                return $text;
            }
        }
        // Any other text field that holds the attribute's name.
        foreach ($attr as $key => $v) {
            if (is_string($key) && is_string($v) && trim($v) !== '' && preg_match('/name/i', $key) && ! preg_match('/value|unit|group/i', $key)) {
                return trim($v);
            }
        }

        return '';
    }

    /**
     * What to tell the user about a field: Shein's own remark for it plus how the value is entered.
     *
     * @param  array<string, mixed>  $attr
     */
    private function attributeHint(array $attr, bool $hasOptions): string
    {
        $parts = [];
        foreach ($attr as $key => $v) {
            if (! is_string($key) || ! preg_match('/remark|tip|desc|explain|doc/i', $key)) {
                continue;
            }
            $texts = [];
            if (is_string($v)) {
                $texts[] = $v;
            } elseif (is_array($v)) {
                array_walk_recursive($v, static function ($item, $k) use (&$texts): void {
                    if (is_string($item) && preg_match('/[A-Za-z]{3}/', $item) && ! preg_match('/^https?:/i', $item) && ! in_array($k, ['language', 'lang'], true)) {
                        $texts[] = $item;
                    }
                });
            }
            foreach ($texts as $t) {
                $t = trim(strip_tags($t));
                if ($t !== '' && ! in_array($t, $parts, true)) {
                    $parts[] = mb_substr($t, 0, 300);
                }
            }
        }
        $max = (int) ($attr['attribute_input_num'] ?? $attr['attributeInputNum'] ?? 0);
        $isMulti = (int) ($attr['attribute_type'] ?? $attr['attributeType'] ?? 0) === 3;
        $parts[] = $hasOptions
            ? 'Pick the value that matches this SKU from the list.'.($isMulti ? ' (more than one may apply)' : '')
            : 'Type the value exactly as it is on the product'.($max > 0 ? ' (up to '.$max.' characters)' : '').'.';

        return implode(' ', $parts);
    }

    /** @param  array<string, mixed>|null  $attr */
    private function templateValueName(?array $attr, int $valueId): string
    {
        foreach ($this->attributeValues($attr) as $v) {
            if ($v['id'] === $valueId) {
                return $v['name'];
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    private function publishEachAsSingle(
        array $skus,
        string $parentHint,
        ?int $categoryId,
        ?string $categoryName,
        ?float $weightLb
    ): array {
        $ok = [];
        $fail = [];
        $listed = [];
        $lastId = null;
        $missingAttrs = [];
        foreach ($skus as $sku) {
            $one = $this->publishSkus([$sku], false, 'single', $parentHint, $categoryId, $categoryName, $weightLb);
            foreach ((array) ($one['missing_attributes'] ?? []) as $ask) {
                $missingAttrs[] = $ask;
            }
            if ($one['success'] ?? false) {
                $ok[] = $one['message'] ?? ('Published '.$sku);
                foreach ($one['skus'] ?? [$sku] as $listedSku) {
                    $listed[] = $listedSku;
                }
                if (! empty($one['goods_id'])) {
                    $lastId = $one['goods_id'];
                }
            } else {
                $fail[] = $sku.': '.($one['message'] ?? 'Publish failed');
            }
        }

        return [
            'success' => $fail === [],
            'message' => trim(implode(' ', $ok).($fail !== [] ? ' '.implode(' ', $fail) : '')),
            'goods_id' => $lastId,
            'sku_id' => $lastId,
            'skus' => array_values(array_unique($listed)),
            'missing_attributes' => $missingAttrs,
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return array{id: string, path: string, name: string, product_type_id?: int, brand_code?: string}
     */
    private function resolveCategory(array $skus, ?int $categoryId, ?string $categoryName): array
    {
        $empty = ['id' => '', 'path' => '', 'name' => '', 'product_type_id' => 0, 'brand_code' => ''];
        $explicitId = $categoryId !== null && $categoryId > 0 ? $categoryId : 0;
        $name = trim((string) $categoryName);
        if ($explicitId <= 0 && preg_match('/^\d{3,}$/', $name)) {
            $explicitId = (int) $name;
            $name = '';
        }

        if ($explicitId > 0) {
            $leaf = $this->api->findListingCategory($explicitId);
            if ($leaf) {
                return [
                    'id' => $leaf['id'],
                    'path' => $name !== '' ? $name : $leaf['path'],
                    'name' => $leaf['name'],
                    'product_type_id' => (int) ($leaf['product_type_id'] ?? 0),
                    'brand_code' => '',
                ];
            }
        }

        if ($name !== '') {
            $fromName = $this->categoryFromSearch($name);
            if ($fromName['id'] !== '') {
                return $fromName;
            }
        }

        $fromSibling = $this->categoryFromListedSibling($skus);
        if ($fromSibling['id'] !== '') {
            return $fromSibling;
        }

        $fromDraft = $this->categoryFromDraft($skus);
        if ($fromDraft['id'] !== '') {
            return $fromDraft;
        }

        $title = '';
        foreach ($skus as $sku) {
            $product = $this->findProduct($sku);
            if (! $product) {
                continue;
            }
            $title = $this->resolveTitle($product, $sku, ListingManagerAmazonHydrator::hydrate($sku, false));
            if ($title !== '') {
                break;
            }
        }
        if ($title !== '') {
            $fromTitle = $this->categoryFromSearch($title);
            if ($fromTitle['id'] !== '') {
                return $fromTitle;
            }
        }

        return $empty;
    }

    /**
     * @return array{id: string, path: string, name: string, product_type_id: int, brand_code: string}
     */
    private function categoryFromSearch(string $query): array
    {
        $empty = ['id' => '', 'path' => '', 'name' => '', 'product_type_id' => 0, 'brand_code' => ''];
        try {
            $result = $this->api->searchListingCategories($query, $query);
        } catch (\Throwable $e) {
            Log::warning('Shein listing publish: category search failed', ['q' => $query, 'error' => $e->getMessage()]);

            return $empty;
        }
        $row = $result['categories'][0] ?? null;
        if (! is_array($row) || trim((string) ($row['id'] ?? '')) === '') {
            return $empty;
        }
        $path = trim((string) ($row['path'] ?? ''));

        return [
            'id' => (string) $row['id'],
            'path' => $path !== '' ? $path : 'Category '.$row['id'],
            'name' => $path !== '' ? (string) preg_replace('/^.*(?: - |>|\/)\s*/', '', $path) : '',
            'product_type_id' => (int) ($row['product_type_id'] ?? 0),
            'brand_code' => '',
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return array{id: string, path: string, name: string, product_type_id: int, brand_code: string}
     */
    private function categoryFromListedSibling(array $skus): array
    {
        $empty = ['id' => '', 'path' => '', 'name' => '', 'product_type_id' => 0, 'brand_code' => ''];
        $candidates = $skus;
        foreach ($skus as $sku) {
            $product = $this->findProduct($sku);
            if (! $product) {
                continue;
            }
            foreach (ListingManagerFamily::siblingSkus($this->groupKey($product), $sku) as $sibling) {
                $candidates[] = $sibling;
            }
        }
        $candidates = $this->uniqueSkus($candidates);
        if ($candidates === [] || ! Schema::hasTable('shein_metrics')) {
            return $empty;
        }

        $rows = SheinMetric::query()
            ->whereIn('sku', $candidates)
            ->where(function ($q) {
                $q->where('price', '>', 0)
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('shein_sku_code')->where('shein_sku_code', '!=', '');
                    });
            })
            ->get(['sku', 'shein_sku_code', 'category', 'raw_data']);

        foreach ($rows as $row) {
            $code = trim((string) ($row->shein_sku_code ?? ''));
            $lookup = $code !== '' ? $code : trim((string) $row->sku);
            $tax = $this->api->taxonomyFromListedProduct($lookup);
            $categoryId = (int) ($tax['category_id'] ?? 0);
            $productTypeId = (int) ($tax['product_type_id'] ?? 0);
            if ($categoryId <= 0) {
                continue;
            }
            if ($productTypeId <= 0) {
                $leaf = $this->api->findListingCategory($categoryId);
                $productTypeId = (int) ($leaf['product_type_id'] ?? 0);
            }
            $path = trim((string) ($tax['path'] ?: $row->category ?: ''));

            return [
                'id' => (string) $categoryId,
                'path' => ($path !== '' ? $path : 'Category '.$categoryId).' (from a listed sibling)',
                'name' => $path,
                'product_type_id' => $productTypeId,
                'brand_code' => trim((string) ($tax['brand_code'] ?? '')),
            ];
        }

        return $empty;
    }

    /**
     * @param  list<string>  $skus
     * @return array{id: string, path: string, name: string, product_type_id: int, brand_code: string}
     */
    private function categoryFromDraft(array $skus): array
    {
        $empty = ['id' => '', 'path' => '', 'name' => '', 'product_type_id' => 0, 'brand_code' => ''];
        if (! Schema::hasTable('listing_manager_channel_drafts') || ! Schema::hasTable('channel_master')) {
            return $empty;
        }

        $rows = ListingManagerChannelDraft::query()
            ->join('channel_master', 'channel_master.id', '=', 'listing_manager_channel_drafts.channel_id')
            ->whereIn('listing_manager_channel_drafts.seller_sku', $skus)
            ->get(['listing_manager_channel_drafts.listing_details', 'channel_master.channel']);

        foreach ($rows as $row) {
            $key = ListingChannelCounts::normalize((string) $row->channel);
            if ($key !== 'shein') {
                continue;
            }
            $raw = $row->listing_details;
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : [];
            }
            $details = is_array($raw) ? $raw : [];
            $id = (int) preg_replace('/\D+/', '', (string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
            $path = trim((string) ($details['primary_category_path'] ?? $details['category_name'] ?? $details['category'] ?? ''));
            $productTypeId = (int) ($details['product_type_id'] ?? $details['productTypeId'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if ($productTypeId <= 0) {
                $leaf = $this->api->findListingCategory($id);
                $productTypeId = (int) ($leaf['product_type_id'] ?? 0);
                if ($path === '') {
                    $path = (string) ($leaf['path'] ?? '');
                }
            }

            return [
                'id' => (string) $id,
                'path' => $path !== '' ? $path.' (from Listing Manager)' : 'Category '.$id.' (from Listing Manager)',
                'name' => $path,
                'product_type_id' => $productTypeId,
                'brand_code' => trim((string) ($details['brand_code'] ?? '')),
            ];
        }

        return $empty;
    }

    /**
     * @param  list<string>  $skuRows
     * @param  list<array{image_sort: int, image_type: string, image_url: string}>  $hostedImages
     * @param  array{length: string, width: string, height: string}  $dims
     * @param  list<array<string, mixed>>  $saleAttrs
     * @return list<array<string, mixed>>
     */
    private function buildSkcList(
        array $skuRows,
        array $hostedImages,
        string $warehouseId,
        int $weightGrams,
        array $dims,
        string $subSite,
        string $currency,
        array $saleAttrs,
        array $saleChoices = [],
        array &$imageProblems = []
    ): array {
        $out = [];
        foreach ($skuRows as $i => $sku) {
            $childHydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
            $childPrice = $this->resolvePrice($sku, $childHydrated);
            if ($childPrice === null || $childPrice <= 0) {
                continue;
            }
            $qty = max(1, $this->resolveQuantity($sku, $childHydrated));
            $childDims = $this->resolveDimensionsCm([], $childHydrated);
            $childWeight = $this->resolveWeightGrams([], $childHydrated, null);
            $skuPayload = [
                'supplier_sku' => $sku,
                'height' => $childDims['height'],
                'length' => $childDims['length'],
                'width' => $childDims['width'],
                'weight' => (string) $childWeight,
                'mall_state' => 1,
                'stop_purchase' => 1,
                'stock_info_list' => [[
                    'inventory_num' => $qty,
                    'supplier_warehouse_id' => $warehouseId,
                ]],
                'price_info_list' => [[
                    'base_price' => $childPrice,
                    'currency' => $currency,
                    'sub_site' => $subSite,
                ]],
            ];
            // Sale attributes come from the SKU's own data (resolveSaleChoices), never from the SKU's position.
            $choice = $saleChoices[$sku] ?? [];
            if (! empty($choice['sub'])) {
                $skuPayload['sale_attribute_list'] = [$choice['sub']];
            }

            $variationImages = \App\Support\Marketplace\VariationListingContent::active();
            $colorImages = $variationImages
                ? ListingManagerAmazonHydrator::variationSkuImageUrls($sku, 8)
                : ListingManagerAmazonHydrator::colorImageUrls($sku, null, 8);
            $imageInfo = $colorImages !== [] ? $this->api->uploadListingImages($colorImages) : [];
            // A variation keeps its own photos (another colour's pictures are not substituted); a single listing
            // uses the listing images. No pictures at all stops the publish instead of creating an empty listing.
            $imageList = $imageInfo !== [] ? $imageInfo : ($variationImages ? [] : $hostedImages);
            if ($imageList === []) {
                $imageProblems[] = $sku;

                continue;
            }
            $skc = [
                'image_info' => ['image_info_list' => $imageList],
                'sku_list' => [$skuPayload],
            ];
            if (! empty($choice['main'])) {
                $skc['sale_attribute'] = $choice['main'];
            }
            $out[] = $skc;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $saleAttrs
     * @return array<string, mixed>|null
     */
    private function pickSaleAttribute(array $saleAttrs, bool $main): ?array
    {
        $mainHits = [];
        $other = [];
        foreach ($saleAttrs as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $label = (int) ($attr['attribute_label'] ?? $attr['attributeLabel'] ?? 0);
            if ($label === 1) {
                $mainHits[] = $attr;
            } else {
                $other[] = $attr;
            }
        }
        if ($main) {
            return $mainHits[0] ?? $other[0] ?? null;
        }

        return $other[0] ?? ($mainHits[1] ?? null);
    }

    /**
     * @param  array<string, mixed>|null  $attr
     * @return list<array{id: int, name: string}>
     */
    private function attributeValues(?array $attr): array
    {
        if (! is_array($attr)) {
            return [];
        }
        $list = $attr['attribute_value_info_list'] ?? $attr['attributeValueInfoList'] ?? null;
        if (! is_array($list) || $list === []) {
            // Same list under another name: any list of rows that carry a value id.
            $list = [];
            foreach ($attr as $key => $candidate) {
                if (! is_string($key) || ! is_array($candidate) || $candidate === [] || ! preg_match('/value|option/i', $key)) {
                    continue;
                }
                $firstRow = reset($candidate);
                if (is_array($firstRow) && $this->valueRowId($firstRow) > 0) {
                    $list = $candidate;
                    break;
                }
            }
        }
        $out = [];
        $seen = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = $this->valueRowId($row);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = ['id' => $id, 'name' => $this->valueRowName($row)];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $row */
    private function valueRowId(array $row): int
    {
        foreach (['attribute_value_id', 'attributeValueId', 'value_id', 'valueId', 'id'] as $key) {
            if (isset($row[$key]) && is_numeric($row[$key]) && (int) $row[$key] > 0) {
                return (int) $row[$key];
            }
        }

        return 0;
    }

    /** @param  array<string, mixed>  $row */
    private function valueRowName(array $row): string
    {
        foreach (['attribute_value_en', 'attributeValueEn', 'attribute_value_name_en', 'attribute_value', 'attributeValue', 'attribute_value_name', 'value_name', 'valueName', 'name'] as $key) {
            if (isset($row[$key]) && is_string($row[$key]) && trim($row[$key]) !== '') {
                return trim($row[$key]);
            }
        }
        foreach ($row as $key => $list) {
            if (is_string($key) && is_array($list) && $list !== [] && preg_match('/name|value|multi|language/i', $key)) {
                $text = $this->multiLanguageText($list);
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return '';
    }

    /**
     * Text out of a per-language list such as [{language: "en", name: "Material"}]; English first.
     *
     * @param  array<int|string, mixed>  $list
     */
    private function multiLanguageText(array $list): string
    {
        $first = '';
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $text = '';
            foreach (['name', 'attribute_name', 'attribute_value', 'value', 'text', 'remark'] as $key) {
                if (isset($row[$key]) && is_string($row[$key]) && trim($row[$key]) !== '') {
                    $text = trim($row[$key]);
                    break;
                }
            }
            if ($text === '') {
                continue;
            }
            if (strtolower(substr((string) ($row['language'] ?? $row['lang'] ?? ''), 0, 2)) === 'en') {
                return $text;
            }
            $first = $first !== '' ? $first : $text;
        }

        return $first;
    }

    /** @var array<string, array<string, string>> */
    private array $attributeAnswerCache = [];

    /** True when the live Shein product being edited was in the Delisted (off shelf) tab. */
    private bool $liveWasOffShelf = false;

    /**
     * Lookup keys for an attribute / specification name: letters and digits only, with and without a trailing
     * "(W)"-style unit, colour spelled "color".
     *
     * @return list<string>
     */
    private static function attributeKeys(string $name): array
    {
        $norm = static fn (string $s): string => str_replace('colour', 'color', strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $s)));
        $keys = [$norm($name), $norm((string) preg_replace('/\([^)]*\)/', '', $name))];

        return array_values(array_unique(array_filter($keys, static fn ($k) => $k !== '')));
    }

    /**
     * Data this SKU really has for category fields, by attribute key. Later sources win:
     * specs pushed to other marketplaces, Technical Specifications, answers saved from the "missing attributes" window.
     *
     * @return array<string, string>
     */
    private function attributeAnswers(string $sku): array
    {
        $sku = trim($sku);
        if (isset($this->attributeAnswerCache[$sku])) {
            return $this->attributeAnswerCache[$sku];
        }
        $out = [];
        $add = static function ($name, $value) use (&$out): void {
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '' || ! is_string($name)) {
                return;
            }
            foreach (self::attributeKeys($name) as $key) {
                $out[$key] = $value;
            }
        };
        try {
            foreach (app(\App\Services\ProductMaster\BackstageSpecificationStore::class)->latestForSku($sku, 'shein') as $row) {
                $add($row['key'] ?? '', $row['value'] ?? '');
            }
        } catch (\Throwable $e) {
            Log::warning('Shein publish: could not read stored specifications', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
        $product = $this->findProduct($sku);
        if ($product) {
            $specs = $product->description_v2_specifications ?? [];
            if (is_array($specs)) {
                foreach ($specs as $spec) {
                    if (is_array($spec)) {
                        $add((string) ($spec['key'] ?? ''), $spec['value'] ?? '');
                    }
                }
            }
            $values = is_array($product->Values) ? $product->Values : [];
            $saved = $values['shein_attributes'] ?? [];
            if (is_array($saved)) {
                foreach ($saved as $name => $value) {
                    $add((string) $name, $value);
                }
            }
        }

        return $this->attributeAnswerCache[$sku] = $out;
    }

    /**
     * @param  list<array<string, string>>  $answerSets  answers of the SKUs to look in, best first
     */
    private function answerFor(array $answerSets, string $attributeName): string
    {
        foreach ($answerSets as $answers) {
            foreach (self::attributeKeys($attributeName) as $key) {
                if (($answers[$key] ?? '') !== '') {
                    return $answers[$key];
                }
            }
        }

        return '';
    }

    /**
     * The allowed value that is the given text: same words, or the only option containing / contained in it.
     *
     * @param  list<array{id: int, name: string}>  $options
     * @return array{id: int, name: string}|null
     */
    private function matchOption(array $options, string $text): ?array
    {
        $key = static fn (string $s): string => strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $s));
        $want = $key($text);
        if ($want === '') {
            return null;
        }
        foreach ($options as $o) {
            if ($key($o['name']) === $want) {
                return $o;
            }
        }
        $hits = [];
        foreach ($options as $o) {
            $k = $key($o['name']);
            if (strlen($k) >= 3 && strlen($want) >= 3 && (str_contains($want, $k) || str_contains($k, $want))) {
                $hits[] = $o;
            }
        }

        return count($hits) === 1 ? $hits[0] : null;
    }

    /**
     * @param  array<string, mixed>  $attr
     * @return array<string, mixed>
     */
    private function attributePrompt(string $sku, array $attr, bool $required = true): array
    {
        $names = [];
        foreach ($this->attributeValues($attr) as $v) {
            if ($v['name'] !== '') {
                $names[$v['name']] = true;
            }
        }

        $id = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
        $name = $this->attributeLabel($attr);
        if ($name === '' || $names === []) {
            Log::warning('Shein publish: attribute without a '.($name === '' ? 'readable name' : 'dropdown list'), [
                'attribute_id' => $id,
                'keys' => array_keys($attr),
                'sample' => mb_substr((string) json_encode($attr, JSON_UNESCAPED_UNICODE), 0, 1500),
            ]);
        }
        if ($name === '') {
            $name = 'Shein attribute #'.$id;
        }

        return [
            'sku' => $sku,
            'attribute_id' => $id,
            'name' => $name,
            'hint' => $this->attributeHint($attr, $names !== []),
            'control' => $names !== [] ? 'select' : 'text',
            'options' => array_slice(array_keys($names), 0, 300),
            'sensitive' => $required,
            'unit' => '',
        ];
    }

    /**
     * Product (SPU) level fields of the category. A field is sent only with data this SKU has for it; a required
     * field without data is returned as a question instead. Optional fields without data are left out.
     *
     * @param  list<array<string, mixed>>  $attrs
     * @param  list<string>  $skuRows
     * @param  array<int, list<int>>  $avoid  values Shein reported as triggering further required fields
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function resolveProductAttributes(array $attrs, string $primarySku, array $skuRows, array $avoid): array
    {
        $sets = [$this->attributeAnswers($primarySku)];
        foreach ($skuRows as $other) {
            if ($other !== $primarySku) {
                $sets[] = $this->attributeAnswers($other);
            }
        }

        $out = [];
        $missing = [];
        foreach ($attrs as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $attrId = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
            if ($attrId <= 0) {
                continue;
            }
            $label = $this->attributeLabel($attr);
            if ($label === '') {
                $label = 'Shein attribute #'.$attrId;
            }
            $required = (int) ($attr['attribute_status'] ?? $attr['attributeStatus'] ?? 0) === 3;
            $options = $this->attributeValues($attr);
            $text = $this->answerFor($sets, $label);

            if ($text !== '') {
                if ($options === []) {
                    $out[] = ['attribute_id' => $attrId, 'attribute_extra_value' => mb_substr($text, 0, 100)];

                    continue;
                }
                $hit = $this->matchOption(
                    array_values(array_filter($options, static fn ($o) => ! in_array($o['id'], $avoid[$attrId] ?? [], true))),
                    $text
                );
                if ($hit !== null) {
                    $out[] = ['attribute_id' => $attrId, 'attribute_value_id' => $hit['id']];

                    continue;
                }
                if ($required) {
                    $missing[] = $this->attributePrompt($primarySku, $attr);
                }

                continue;
            }

            // The SKU is its own model number (same as MPN on the other marketplaces).
            if ($options === [] && str_contains(mb_strtolower($label), 'model')) {
                $out[] = ['attribute_id' => $attrId, 'attribute_extra_value' => mb_substr($primarySku, 0, 100)];

                continue;
            }
            if ($required) {
                $missing[] = $this->attributePrompt($primarySku, $attr);
            }
        }

        return [$out, $missing];
    }

    /**
     * Colour / size style options (sale attributes) per SKU, from that SKU's own data. A SKU with no data for the
     * main one is asked for; the secondary one is asked only when the category marks it required.
     *
     * @param  list<string>  $skuRows
     * @param  list<array<string, mixed>>  $saleAttrs
     * @return array{0: array<string, array{main?: array<string, int>, sub?: array<string, int>}>, 1: list<array<string, mixed>>}
     */
    private function resolveSaleChoices(array $skuRows, array $saleAttrs): array
    {
        $main = $this->pickSaleAttribute($saleAttrs, true);
        $sub = $this->pickSaleAttribute($saleAttrs, false);
        if ($main !== null && $sub !== null && $this->attributeLabel($main) === $this->attributeLabel($sub)
            && (int) ($main['attribute_id'] ?? $main['attributeId'] ?? 0) === (int) ($sub['attribute_id'] ?? $sub['attributeId'] ?? 0)) {
            $sub = null;
        }

        $choices = [];
        $missing = [];
        foreach ($skuRows as $sku) {
            $sets = [$this->attributeAnswers($sku)];
            foreach ([['main', $main, true], ['sub', $sub, false]] as [$slot, $attr, $isMain]) {
                if (! is_array($attr)) {
                    continue;
                }
                $options = $this->attributeValues($attr);
                if ($options === []) {
                    continue;
                }
                $id = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
                $hit = null;
                $text = $this->answerFor($sets, $this->attributeLabel($attr) ?: 'Shein attribute #'.$id);
                if ($text !== '') {
                    $hit = $this->matchOption($options, $text);
                }
                if ($hit !== null) {
                    $choices[$sku][$slot] = ['attribute_id' => $id, 'attribute_value_id' => $hit['id']];

                    continue;
                }
                $required = $isMain || (int) ($attr['attribute_status'] ?? $attr['attributeStatus'] ?? 0) === 3;
                if ($required) {
                    $missing[] = $this->attributePrompt($sku, $attr);
                }
            }
        }

        return [$choices, $missing];
    }

    /**
     * @param  list<array<string, mixed>>  $asks
     * @return array{success: false, message: string, missing_attributes: list<array<string, mixed>>}
     */
    private function needsAttributesResult(array $asks, string $categoryPath, string $shieinNote = ''): array
    {
        $names = [];
        foreach ($asks as $ask) {
            $names[(string) ($ask['name'] ?? '')] = true;
        }
        $message = 'Not published yet: Shein category'.($categoryPath !== '' ? ' "'.$categoryPath.'"' : '').' needs '
            .implode(', ', array_slice(array_keys($names), 0, 8)).(count($names) > 8 ? ' and more' : '')
            .' and the SKU has no data for it. Fill it in the window that opens; nothing is guessed and nothing was sent to Shein.';
        if ($shieinNote !== '') {
            $message = $shieinNote.' | '.$message;
        }

        return ['success' => false, 'message' => $message, 'missing_attributes' => array_values($asks)];
    }

    /**
     * Questions for "... Z(1002330) is required" answers from Shein, for fields of the category not sent yet.
     *
     * @param  list<string>  $validation
     * @param  array<string, mixed>  $template
     * @param  array<int, bool>  $alreadySent
     * @return list<array<string, mixed>>
     */
    private function promptsFromValidation(array $validation, array $template, string $sku, array $alreadySent): array
    {
        $byId = [];
        foreach (array_merge($template['all'] ?? [], $template['sale'] ?? []) as $attr) {
            if (is_array($attr)) {
                $id = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
                if ($id > 0) {
                    $byId[$id] = $attr;
                }
            }
        }
        $asks = [];
        foreach ($validation as $line) {
            if (! preg_match_all('/([^,，|]+?)\((\d+)\)\s+is required/iu', (string) $line, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as $hit) {
                $id = (int) $hit[2];
                if (! isset($byId[$id]) || isset($alreadySent[$id]) || isset($asks[$id])) {
                    continue;
                }
                $asks[$id] = $this->attributePrompt($sku, $byId[$id]);
            }
        }

        return array_values($asks);
    }

    private function imageErrorText(): string
    {
        $errors = $this->api->lastImageErrors();
        if ($errors === []) {
            return ' Check that the Image Master photos are public https URLs.';
        }

        return ' Shein said: '.implode(' | ', array_slice($errors, 0, 4)).(count($errors) > 4 ? ' (+'.(count($errors) - 4).' more)' : '');
    }

    /**
     * Required template attributes. Dropdowns send a neutral allowed value (see pickAttributeValue),
     * skipping values Shein reported as triggering extra required attributes. Manual fields
     * such as Product Model have no value id, so they go out as attribute_extra_value.
     *
     * @param  list<array<string, mixed>>  $attrs
     * @param  array<int, list<int>>  $avoid
     * @return list<array{attribute_id: int, attribute_value_id?: int, attribute_extra_value?: string}>
     */
    private function productAttributePayload(array $attrs, string $extraFallback = '', array $avoid = []): array
    {
        $extraFallback = trim($extraFallback);
        if ($extraFallback === '') {
            $extraFallback = 'Standard';
        }
        $out = [];
        foreach ($attrs as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $attrId = (int) ($attr['attribute_id'] ?? $attr['attributeId'] ?? 0);
            if ($attrId <= 0) {
                continue;
            }
            $name = mb_strtolower(trim((string) ($attr['attribute_name'] ?? $attr['attributeName'] ?? $attr['attribute_name_en'] ?? '')));
            $values = $this->attributeValues($attr);
            $valueId = (int) ($this->pickAttributeValue($attr, $avoid[$attrId] ?? [])['id'] ?? 0);
            if ($values !== [] && $valueId <= 0) {
                continue;
            }
            if ($valueId > 0) {
                $out[] = [
                    'attribute_id' => $attrId,
                    'attribute_value_id' => $valueId,
                ];
                continue;
            }
            $status = (int) ($attr['attribute_status'] ?? $attr['attributeStatus'] ?? 0);
            if ($status !== 3 && ! str_contains($name, 'model')) {
                continue;
            }
            $out[] = [
                'attribute_id' => $attrId,
                'attribute_extra_value' => mb_substr($extraFallback, 0, 100),
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $seedSkus
     * @return list<string>
     */
    private function expandToPublishableSiblings(array $seedSkus): array
    {
        $seeds = ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', $seedSkus)->get();
        $parentKeys = [];
        foreach ($seeds as $product) {
            $parentKeys[$this->groupKey($product)] = true;
        }
        $children = collect();
        foreach (array_keys($parentKeys) as $parent) {
            $group = ProductMaster::query()
                ->whereNull('deleted_at')
                ->where('parent', $parent)
                ->whereRaw('UPPER(TRIM(sku)) NOT LIKE ?', ['PARENT%'])
                ->orderBy('sku')
                ->get();
            if ($group->isEmpty()) {
                $group = $seeds->filter(function ($product) use ($parent) {
                    return $this->groupKey($product) === $parent
                        && stripos((string) $product->sku, 'PARENT') === false;
                })->values();
            }
            $children = $children->concat($group);
        }

        return $this->filterPublishable(
            $children->map(fn ($p) => trim((string) $p->sku))->filter()->unique()->values()->all()
        );
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function filterPublishable(array $skus): array
    {
        $cfg = ChannelListingRegistry::get('shein');
        $listedMap = $cfg ? ChannelListingRegistry::loadListedIds($cfg, $skus) : [];
        $dataView = $cfg['dataView'] ?? null;
        $nrValues = ($dataView && class_exists($dataView))
            ? ListingCountsEngine::loadNrValues($dataView, $skus)
            : collect();
        $products = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereIn('sku', $skus)
            ->get()
            ->keyBy(fn ($row) => strtolower(trim((string) $row->sku)));

        $out = [];
        foreach ($skus as $sku) {
            $sku = trim($sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            if (trim((string) ($listedMap[strtolower($sku)] ?? '')) !== '') {
                continue;
            }
            $product = $products->get(strtolower($sku));
            if (! $product) {
                continue;
            }
            $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
            if ($this->publicImages($hydrated['images'] ?? [], $product, $sku) === []) {
                continue;
            }
            $out[] = $sku;
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string, mixed>  $hydrated
     */
    private function resolveTitle(ProductMaster $product, string $sku, array $hydrated = []): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::titleFor($product);
        if ($fromVariation !== null) {
            return $fromVariation;
        }
        foreach (['title80', 'title100', 'title150', 'title60'] as $field) {
            $title = trim((string) ($product->{$field} ?? ''));
            if ($title !== '') {
                return $title;
            }
        }
        $fromHydrate = trim((string) ($hydrated['title'] ?? ''));
        if ($fromHydrate !== '') {
            return $fromHydrate;
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return trim((string) ($shopify->product_title ?? $shopify->title ?? $product->parent ?? $sku));
    }

    /**
     * @param  array<string, mixed>  $hydrated
     */
    private function resolvePrice(string $sku, array $hydrated = []): ?float
    {
        return LmpStdPrice::forSku($sku);
    }

    /**
     * @param  array<string, mixed>  $hydrated
     */
    private function resolveQuantity(string $sku, array $hydrated = []): int
    {
        $live = ListingManagerAmazonHydrator::shopifyQuantity($sku, false);
        if ($live !== null) {
            return max(0, $live);
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return max(0, (int) ($shopify->available_to_sell ?? $shopify->inv ?? $hydrated['quantity'] ?? 0));
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $hydrated
     */
    private function resolveWeightGrams(array $details, array $hydrated, ?float $weightLb): int
    {
        $sku = trim((string) ($hydrated['sku'] ?? $details['sku'] ?? $details['mpn'] ?? ''));
        $pkg = $sku !== '' ? ListingManagerAmazonHydrator::dimWtPackage($sku) : ['weight_lb' => '', 'weight_oz' => ''];
        $lb = (float) ($pkg['weight_lb'] ?? 0) + ((float) ($pkg['weight_oz'] ?? 0) / 16);
        if ($lb <= 0) {
            $lb = (float) ($details['package_weight_lb'] ?? $hydrated['package_weight_lb'] ?? 0);
            $oz = (float) ($details['package_weight_oz'] ?? $hydrated['package_weight_oz'] ?? 0);
            $lb += $oz / 16;
        }
        if ($lb <= 0) {
            $lb = 1.0;
        }

        return max(1, (int) round($lb * 453.592));
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $hydrated
     * @return array{length: string, width: string, height: string}
     */
    private function resolveDimensionsCm(array $details, array $hydrated): array
    {
        $toCm = static function (float $inches): string {
            $cm = $inches > 0 ? $inches * 2.54 : 0;

            return (string) max(1, (int) round($cm > 0 ? $cm : 25));
        };

        $sku = trim((string) ($hydrated['sku'] ?? $details['sku'] ?? $details['mpn'] ?? ''));
        $pkg = $sku !== '' ? ListingManagerAmazonHydrator::dimWtPackage($sku) : [];

        return [
            'length' => $toCm((float) ($pkg['length'] ?? 0) ?: (float) ($details['package_length'] ?? $hydrated['package_length'] ?? 10)),
            'width' => $toCm((float) ($pkg['width'] ?? 0) ?: (float) ($details['package_width'] ?? $hydrated['package_width'] ?? 8)),
            'height' => $toCm((float) ($pkg['height'] ?? 0) ?: (float) ($details['package_height'] ?? $hydrated['package_height'] ?? 6)),
        ];
    }

    /**
     * @param  mixed  $images
     * @return list<string>
     */
    private function publicImages(mixed $images, ProductMaster $product, string $sku): array
    {
        $fromMaster = ListingManagerAmazonHydrator::publishImageUrls($sku, (string) ($product->parent ?? ''));
        if ($fromMaster !== [] || \App\Support\Marketplace\VariationListingContent::active()) {
            return $fromMaster;
        }

        $urls = [];
        $push = function (string $raw) use (&$urls): void {
            $raw = trim($raw);
            if ($raw === '' || ! preg_match('#^https?://#i', $raw) || in_array($raw, $urls, true)) {
                return;
            }
            $urls[] = $raw;
        };
        if (is_array($images)) {
            foreach ($images as $url) {
                $push((string) $url);
            }
        }
        foreach ([$product->main_image ?? '', $product->main_image_brand ?? ''] as $url) {
            $push((string) $url);
        }
        for ($i = 1; $i <= 19; $i++) {
            $push((string) ($product->{'image'.$i} ?? ''));
        }
        if ($urls === []) {
            foreach ((ListingManagerAmazonHydrator::hydrate($sku, false)['images'] ?? []) as $url) {
                $push((string) $url);
            }
        }

        return array_slice($urls, 0, 9);
    }

    /**
     * @param  list<string>  $skus
     */
    private function existingSpuName(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '' || ! Schema::hasTable('shein_metrics') || ! Schema::hasColumn('shein_metrics', 'spu_name')) {
            return '';
        }
        try {
            return trim((string) SheinMetric::query()->where('sku', $sku)->value('spu_name'));
        } catch (\Throwable) {
            return '';
        }
    }

    private function persistListed(array $skus, string $spu, string $skuCode, mixed $price, string $title, string $category): void
    {
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            try {
                $this->api->persistSheinMetricRow([
                    'sku' => $sku,
                    'shein_sku_code' => $skuCode !== '' ? $skuCode : null,
                    'spu_name' => $spu !== '' ? $spu : null,
                    'price' => $price,
                    'quantity' => $this->resolveQuantity($sku),
                    'product_name' => $title,
                    'category' => $category !== '' ? $category : null,
                    'status' => 'active',
                ]);
            } catch (\Throwable $e) {
                Log::warning('Shein listing publish: persist failed', [
                    'sku' => $sku,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function forgetListingCaches(): void
    {
        try {
            Cache::forget(ListingChannelCounts::TOTAL_CACHE_KEY);
            Cache::forget('listing_channel_counts_v1:shein');
            app(SheinLiveListingsService::class)->clearCache();
        } catch (\Throwable) {
        }
    }

    /**
     * @param  list<string>  $skus
     */
    private function publishBlockReason(array $skus): string
    {
        $cfg = ChannelListingRegistry::get('shein');
        $listedMap = $cfg ? ChannelListingRegistry::loadListedIds($cfg, $skus) : [];
        $reasons = [];
        foreach ($this->uniqueSkus($skus) as $sku) {
            $product = $this->findProduct($sku);
            if (! $product) {
                $reasons[] = $sku.': not in product master';
                continue;
            }
            if (trim((string) ($listedMap[strtolower($sku)] ?? '')) !== '') {
                $reasons[] = $sku.': already listed';
                continue;
            }
            $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
            if ($this->publicImages($hydrated['images'] ?? [], $product, $sku) === []) {
                $reasons[] = $sku.': no public https image';
                continue;
            }
            $reasons[] = $sku.': already listed or NRL';
        }

        return $reasons !== []
            ? implode('; ', $reasons)
            : 'No Missing L child SKUs left to publish (already listed, NRL, or missing images).';
    }

    private function findProduct(string $sku): ?ProductMaster
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        return ProductMaster::query()->whereNull('deleted_at')->where('sku', $sku)->first()
            ?: ProductMaster::query()->whereNull('deleted_at')->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
    }

    private function groupKey(ProductMaster $product): string
    {
        $parent = trim((string) ($product->parent ?? ''));

        return $parent !== '' ? $parent : trim((string) $product->sku);
    }

    private function clipTitle(string $title): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $title) ?? $title);
        $max = max(20, (int) config('services.shein.title_max_length', 80));

        return mb_strlen($title) <= $max ? $title : rtrim(mb_substr($title, 0, $max), " \t-–,.");
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function uniqueSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || isset($out[strtoupper($sku)])) {
                continue;
            }
            $out[strtoupper($sku)] = $sku;
        }

        return array_values($out);
    }
}
