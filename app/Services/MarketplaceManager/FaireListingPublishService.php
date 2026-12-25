<?php

namespace App\Services\MarketplaceManager;

use App\Models\FaireDataView;
use App\Models\FaireListingStatus;
use App\Models\FaireMetric;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\FaireApiService;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Support\Marketplace\ListingCountsEngine;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use App\Support\Marketplace\ListingManagerFamily;
use App\Support\Marketplace\LmpStdPrice;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Publish Missing L SKUs to Faire as parent variation listings.
 */
class FaireListingPublishService
{
    public function __construct(private FaireApiService $api)
    {
    }

    /**
     * @param  list<string>  $skus
     * @param  array{title?: string, images?: list<string>, price?: float|null}  $overrides
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    public function publishSkus(array $skus, bool $expandSiblings = true, string $mode = 'variation', array $overrides = []): array
    {
        $skus = $this->uniqueSkus($skus);
        if ($skus === []) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        if (! $this->api->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Faire API credentials missing. Set FAIRE_ACCESS_TOKEN (or FAIRE_APP_ID / FAIRE_APP_SECRET).',
            ];
        }

        $publishSkus = $expandSiblings
            ? $this->expandToPublishableSiblings($skus)
            : $this->listingManagerSkus($skus);

        if ($publishSkus === []) {
            return [
                'success' => false,
                'message' => $expandSiblings
                    ? 'No Missing L child SKUs left to publish (already listed, NRL, or missing images).'
                    : 'No SKUs left to publish.',
            ];
        }

        $products = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereIn('sku', $publishSkus)
            ->get()
            ->keyBy(fn ($row) => (string) $row->sku);

        $parents = [];
        foreach ($publishSkus as $sku) {
            $product = $products->get($sku);
            if (! $product) {
                return ['success' => false, 'message' => 'SKU not found in product master: '.$sku];
            }
            $parents[$this->groupKey($product)] = true;
        }
        if (count($parents) > 1) {
            return [
                'success' => false,
                'message' => 'Selected SKUs belong to more than one parent. Use Publish selected so each parent is listed as its own variation.',
            ];
        }

        $primarySku = $publishSkus[0];
        $primary = $products->get($primarySku);
        $title = trim((string) ($overrides['title'] ?? ''));
        if ($title === '') {
            $title = $this->resolveTitle($primary, $primarySku);
        }
        if ($title !== '' && mb_strlen($title) > 60) {
            $title = mb_substr($title, 0, 60);
        }
        if ($title === '') {
            return ['success' => false, 'message' => 'No title found (product_master title60 or Shopify product_title).'];
        }

        $overrideImages = [];
        foreach ((array) ($overrides['images'] ?? []) as $url) {
            $url = trim((string) $url);
            if ($url !== '' && ! in_array($url, $overrideImages, true)) {
                $overrideImages[] = $url;
            }
        }
        $overridePrice = isset($overrides['price']) && is_numeric($overrides['price'])
            ? (float) $overrides['price']
            : null;

        $prepared = [];
        foreach ($publishSkus as $sku) {
            $product = $products->get($sku);
            $price = $this->resolveWholesalePrice($sku, $product);
            if ($price === null || $price <= 0) {
                return [
                    'success' => false,
                    'message' => 'Set Std Prc on LMP Overall for '.$sku.'.',
                ];
            }
            $images = $this->productImages($product, $sku);
            if ($images === [] && $overrideImages !== []) {
                $images = $overrideImages;
            }
            if ($images === []) {
                $images = ListingManagerAmazonHydrator::imageMasterUrls($sku);
            }
            if ($images === []) {
                return ['success' => false, 'message' => 'No images on product master for '.$sku.'.'];
            }
            $prepared[] = [
                'sku' => $sku,
                'product' => $product,
                'price' => $price,
                'images' => $images,
                'inv' => $this->shopifyInv($sku),
            ];
        }

        $taxonomyOverride = null;
        $taxonomyId = trim((string) ($overrides['taxonomy_type_id'] ?? $overrides['category_id'] ?? ''));
        if ($taxonomyId !== '') {
            $taxonomyOverride = ['id' => $taxonomyId];
        }

        $mode = strtolower(trim($mode)) === 'single' ? 'single' : 'variation';
        $existingProductId = $mode === 'variation' ? $this->existingParentProductId($primary) : '';
        if ($existingProductId !== '') {
            $result = $this->addVariantsToProduct($existingProductId, $prepared, $title, $primary);
        } else {
            $result = $this->createProduct($title, $primary, $prepared, '', $taxonomyOverride);
        }

        if (! ($result['success'] ?? false)) {
            return $result;
        }

        $productId = (string) ($result['goods_id'] ?? '');
        $tags = $this->normalizeOrganizationTags($overrides['tags'] ?? []);
        if ($productId !== '' && $tags !== []) {
            try {
                $this->api->replaceProductCustomTags($productId, $tags);
            } catch (\Throwable $e) {
                // Product is live; tags can be added later in the Faire brand portal.
            }
        }
        try {
            $this->persistListed($prepared, $productId, $title);
        } catch (\Throwable $e) {
            // Product is already on Faire; local Missing L refresh can catch up on next sync.
        }

        return [
            'success' => true,
            'message' => $result['message'] ?? ('Published '.count($prepared).' variation(s) to Faire.'),
            'goods_id' => $productId,
            'sku_id' => $productId,
            'skus' => $publishSkus,
        ];
    }

    /**
     * @param  list<string>  $seedSkus
     * @return list<string>
     */
    private function expandToPublishableSiblings(array $seedSkus): array
    {
        $seeds = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereIn('sku', $seedSkus)
            ->get();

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
     * Listing Manager publish: keep the requested SKUs (no Missing L / already-listed filter).
     *
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function listingManagerSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $out[] = $sku;
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function filterPublishable(array $skus): array
    {
        $cfg = ChannelListingRegistry::get('faire');
        $listedMap = $cfg ? ChannelListingRegistry::loadListedIds($cfg, $skus) : [];
        $nrValues = ListingCountsEngine::loadNrValues(FaireDataView::class, $skus);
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
            if (! $product || $this->productImages($product, $sku) === []) {
                continue;
            }
            $out[] = $sku;
        }

        return $out;
    }

    /**
     * @param  list<array{sku: string, product: ProductMaster, price: float, images: list<string>, inv: int}>  $prepared
     * @return array{success: bool, message: string, goods_id?: string}
     */
    private function createProduct(string $title, ProductMaster $primary, array $prepared, string $taxonomyFromProductId = '', ?array $taxonomyOverride = null): array
    {
        $taxonomy = $taxonomyOverride;
        if ($taxonomy === null || trim((string) ($taxonomy['id'] ?? '')) === '') {
            $taxonomy = $this->resolveTaxonomyType($taxonomyFromProductId);
        }
        if ($taxonomy === null) {
            return [
                'success' => false,
                'message' => 'Faire product type is missing. Select a product type on the Product Type tab.',
            ];
        }

        $values = [];
        $gallery = [];
        $variants = [];
        $types = [];
        $usedNames = [];
        foreach ($prepared as $index => $row) {
            $type = ListingManagerFamily::variationType((string) $row['sku']);
            if ($type !== '') {
                $types[$type] = ($types[$type] ?? 0) + 1;
            }
            $value = $this->optionValueForSku((string) $row['sku'], $usedNames);
            $usedNames[] = $value;
            $values[] = $value;
            $prepared[$index]['variation_value'] = $value;
            foreach ($row['images'] as $url) {
                if (! in_array($url, $gallery, true)) {
                    $gallery[] = $url;
                }
            }
        }
        if ($types !== []) {
            arsort($types);
        }
        $optionName = $types !== [] ? (string) array_key_first($types) : 'Variation';
        foreach ($prepared as $row) {
            $variants[] = $this->variantPayload($row, $optionName);
        }

        $description = $this->descriptionFor($primary);
        $short = trim((string) ($primary->title60 ?? ''));
        if ($short === '') {
            $short = substr($title, 0, 75);
        }

        $productToken = (string) Str::uuid();
        $body = [
            'idempotence_token' => $productToken,
            'idempotency_token' => $productToken,
            'name' => $title,
            'unit_multiplier' => 1,
            'minimum_order_quantity' => 1,
            'taxonomy_type' => $taxonomy,
            'variant_option_sets' => [
                ['name' => $optionName, 'values' => $values],
            ],
            'variants' => $variants,
            'made_in_country' => 'CHN',
        ];
        if ($description !== '') {
            $body['description'] = $description;
        }
        if ($short !== '') {
            $body['short_description'] = substr($short, 0, 75);
        }
        if ($gallery !== []) {
            $body['images'] = array_map(static fn (string $url) => ['url' => $url], array_slice($gallery, 0, 8));
        }

        $attributes = $this->productAttributesFor((string) $primary->sku);
        if ($attributes !== []) {
            $body['product_attributes'] = $attributes;
        }

        $res = $this->api->createProduct($body);
        // Faire refuses the whole product when one optional part is wrong: drop the parts one by one (attributes, then
        // measurements, then images), and note what was dropped so it can be sent again with `faire:sync-details`.
        $dropped = [];
        $firstError = (string) ($res['message'] ?? '');
        foreach (['product_attributes', 'measurements', 'images'] as $part) {
            if (! empty($res['success'])) {
                break;
            }
            $had = false;
            if ($part === 'measurements') {
                foreach ($body['variants'] as $i => $variant) {
                    if (isset($variant['measurements'])) {
                        unset($body['variants'][$i]['measurements'], $body['variants'][$i]['case_measurements']);
                        $had = true;
                    }
                }
            } elseif (isset($body[$part])) {
                unset($body[$part]);
                $had = true;
            }
            if (! $had) {
                continue;
            }
            $dropped[] = $part;
            $retryToken = (string) Str::uuid();
            $body['idempotence_token'] = $retryToken;
            $body['idempotency_token'] = $retryToken;
            $res = $this->api->createProduct($body);
        }

        if (empty($res['success'])) {
            return [
                'success' => false,
                'message' => $firstError !== '' ? $firstError : ($res['message'] ?? 'Faire create product failed.'),
            ];
        }

        $productId = (string) ($res['product_id'] ?? '');
        $message = 'Published '.count($prepared).' variation(s) to Faire.';
        if ($productId !== '') {
            // Always send description, item specifics and weight / size once more on their own: the create call does not
            // always keep them (and Faire then names the part it refuses).
            try {
                $sync = $this->syncProductDetails($productId, $prepared, $primary, false);
                if (! $sync['success'] || $dropped !== []) {
                    $message .= ' '.$sync['message'];
                }
            } catch (\Throwable $e) {
                $message .= ' Details could not be sent: '.$e->getMessage();
            }
        }

        return [
            'success' => true,
            'message' => $message,
            'goods_id' => $productId,
        ];
    }

    /** Faire refuses a description of more than 3000 characters on this account. */
    private const DESCRIPTION_MAX = 3000;

    /**
     * The A+ content as plain text (no images, no markup), at most 3000 characters, cut at a word end. Without A+ content
     * the master description (also as text) is used.
     */
    private function descriptionFor(ProductMaster $primary): string
    {
        $text = '';
        try {
            $pack = \App\Support\Marketplace\ListingManagerMasterLoader::contentPack((string) $primary->sku);
            $text = \App\Support\Marketplace\ListingManagerMasterLoader::plainText((string) ($pack['description_aplus'] ?? ''));
        } catch (\Throwable) {
        }
        if (mb_strlen($text) < 40) {
            $text = \App\Support\Marketplace\ListingManagerMasterLoader::plainText((string) \App\Support\Marketplace\VariationListingContent::preferDescription(
                $primary,
                trim((string) ($primary->product_description ?? $primary->description_800 ?? $primary->description_600 ?? ''))
            ));
        }
        $text = trim($text);
        if (mb_strlen($text) <= self::DESCRIPTION_MAX) {
            return $text;
        }
        $cut = mb_substr($text, 0, self::DESCRIPTION_MAX);
        $space = max(mb_strrpos($cut, ' ') ?: 0, mb_strrpos($cut, "\n") ?: 0);

        return rtrim($space > self::DESCRIPTION_MAX - 300 ? mb_substr($cut, 0, $space) : $cut);
    }

    /**
     * Weight and size of a SKU from Dim/Wt Master, in Faire's measurements shape (pounds / inches), or null.
     *
     * @return array{mass_unit: string, weight: float, distance_unit: string, length: float, width: float, height: float}|null
     */
    private function measurementsFor(string $sku): ?array
    {
        try {
            $pkg = ListingManagerAmazonHydrator::dimWtPackage($sku);
        } catch (\Throwable) {
            return null;
        }
        $num = static fn ($v): float => is_numeric(str_replace(',', '', (string) $v)) ? (float) str_replace(',', '', (string) $v) : 0.0;
        $lb = $num($pkg['weight_lb'] ?? 0) + $num($pkg['weight_oz'] ?? 0) / 16;
        $l = $num($pkg['length'] ?? 0);
        $w = $num($pkg['width'] ?? 0);
        $h = $num($pkg['height'] ?? 0);
        if ($lb <= 0 || $l <= 0 || $w <= 0 || $h <= 0) {
            return null;
        }

        return [
            'mass_unit' => 'POUNDS',
            'weight' => round($lb, 2),
            'distance_unit' => 'INCHES',
            'length' => round($l, 2),
            'width' => round($w, 2),
            'height' => round($h, 2),
        ];
    }

    /**
     * Item specifics of the Faire Item Data page (cid_faire_item_specifics) as Faire product_attributes [{name, value}].
     *
     * @return list<array{name: string, value: string}>
     */
    private function productAttributesFor(string $sku): array
    {
        try {
            $table = 'cid_faire_item_specifics';
            if (! Schema::hasTable($table)) {
                return [];
            }
            $row = \Illuminate\Support\Facades\DB::table($table)
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])
                ->first(['specifics']);
            $specifics = $row ? json_decode((string) ($row->specifics ?? ''), true) : [];
            if (! is_array($specifics)) {
                return [];
            }
            $out = [];
            foreach ($specifics as $name => $value) {
                if (is_array($value)) {
                    $value = implode(', ', array_filter(array_map('strval', $value)));
                }
                $name = trim((string) $name);
                $value = trim((string) $value);
                if ($name === '' || $value === '') {
                    continue;
                }
                $out[] = ['name' => mb_substr($name, 0, 100), 'value' => mb_substr($value, 0, 500)];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Sends the description, item specifics (product level) and weight / dimensions (each variant) of the masters to a
     * product that is already on Faire.
     *
     * @param  list<array{sku: string, product: ProductMaster}>  $prepared
     * @return array{success: bool, message: string}
     */
    public function syncProductDetails(string $productId, array $prepared, ProductMaster $primary, bool $verify = true): array
    {
        $notes = [];
        $ok = true;

        $body = [];
        $description = $this->descriptionFor($primary);
        if ($description !== '') {
            $body['description'] = $description;
        }
        $attributes = $this->productAttributesFor((string) $primary->sku);
        if ($body !== [] || $attributes !== []) {
            $res = $this->api->updateProduct($productId, $body + ($attributes !== [] ? ['product_attributes' => $attributes] : []));
            if (empty($res['success']) && $attributes !== []) {
                $attrError = (string) ($res['message'] ?? '');
                $res = $body !== [] ? $this->api->updateProduct($productId, $body) : $res;
                $notes[] = 'Item specifics refused by Faire: '.mb_substr($attrError, 0, 250);
                $ok = false;
            }
            if (empty($res['success']) && $body !== []) {
                $notes[] = 'Description not updated: '.mb_substr((string) ($res['message'] ?? ''), 0, 250);
                $ok = false;
            }
        }

        // A product that was just created may not list its variants for a moment: look again a few times.
        $idBySku = [];
        for ($try = 0; $try < 4; $try++) {
            if ($try > 0) {
                sleep(2);
            }
            $info = $this->api->getProductInfo($productId);
            $variants = (! empty($info['success']) && is_array($info['data']['variants'] ?? null)) ? $info['data']['variants'] : [];
            foreach ($variants as $variant) {
                if (is_array($variant)) {
                    $idBySku[strtoupper(trim((string) ($variant['sku'] ?? '')))] = trim((string) ($variant['id'] ?? ''));
                }
            }
            $missing = false;
            foreach ($prepared as $row) {
                if (($idBySku[strtoupper(trim((string) $row['sku']))] ?? '') === '') {
                    $missing = true;
                }
            }
            if (! $missing) {
                break;
            }
        }
        $done = 0;
        foreach ($prepared as $row) {
            $sku = (string) $row['sku'];
            $measure = $this->measurementsFor($sku);
            if ($measure === null) {
                $notes[] = $sku.': no weight / dimensions in Dim/Wt Master.';
                $ok = false;
                continue;
            }
            $variantId = $idBySku[strtoupper(trim($sku))] ?? '';
            if ($variantId === '') {
                $notes[] = $sku.': not found on the Faire product.';
                $ok = false;
                continue;
            }
            // Item weight / size (measurements) and package weight / size (case_measurements): one unit per case, so the same.
            $res = $this->api->updateVariant($productId, $variantId, ['measurements' => $measure, 'case_measurements' => $measure]);
            if (! empty($res['success'])) {
                $done++;
            } else {
                $notes[] = $sku.' weight/size refused: '.mb_substr((string) ($res['message'] ?? ''), 0, 250);
                $ok = false;
            }
        }

        if ($description === '') {
            $notes[] = 'No A+ text or description found for '.$primary->sku.', so no description was sent.';
            $ok = false;
        }
        if (! $verify) {
            // Publishing: no waiting for Faire's read side; only problems are reported.
            return [
                'success' => $ok,
                'message' => ($ok ? 'Description and weight/size sent.' : 'Details sent with problems.').($notes !== [] ? ' '.implode(' | ', $notes) : ''),
            ];
        }
        if ($attributes === []) {
            $notes[] = 'No item specifics for '.$primary->sku.' on the Faire Item Data page (cid_faire_item_specifics), so none were sent.';
        }

        // Read the product back: what Faire really holds now.
        // Faire's read side lags a few seconds behind a change: look again until it shows what was sent (max ~15 s).
        $liveData = [];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            if ($attempt > 0) {
                sleep(3);
            }
            $live = $this->api->getProductInfo($productId);
            $liveData = (! empty($live['success']) && is_array($live['data'] ?? null)) ? $live['data'] : [];
            if ($liveData === []) {
                continue;
            }
            $descOk = $description === '' || mb_strlen((string) ($liveData['description'] ?? '')) >= mb_strlen($description) * 0.9;
            $measureOk = true;
            foreach ((array) ($liveData['variants'] ?? []) as $v) {
                if (is_array($v) && isset($idBySku[strtoupper(trim((string) ($v['sku'] ?? '')))]) && $this->measurementsFor((string) $v['sku']) !== null
                    && (empty($v['measurements']['length']) || empty($v['case_measurements']['length']))) {
                    $measureOk = false;
                }
            }
            if ($descOk && $measureOk) {
                break;
            }
        }
        $report = 'sent: description '.mb_strlen($description).' chars, '.count($attributes).' item specifics';
        if ($liveData !== []) {
            $liveVariants = [];
            foreach ((array) ($liveData['variants'] ?? []) as $v) {
                if (is_array($v)) {
                    $m = is_array($v['measurements'] ?? null) ? $v['measurements'] : [];
                    $c = is_array($v['case_measurements'] ?? null) ? $v['case_measurements'] : [];
                    $liveVariants[] = trim((string) ($v['sku'] ?? '')).' item '.json_encode($m).' package '.json_encode($c);
                }
            }
            $report .= ' | Faire now holds "'.mb_substr((string) ($liveData['name'] ?? ''), 0, 60).'": description '
                .mb_strlen((string) ($liveData['description'] ?? '')).' chars, '
                .count((array) ($liveData['product_attributes'] ?? [])).' item specifics, '
                .'lifecycle '.($liveData['lifecycle_state'] ?? '?').'; variants: '.implode('; ', $liveVariants);
            if ($description !== '' && mb_strlen((string) ($liveData['description'] ?? '')) < min(mb_strlen($description), 100) / 2) {
                $notes[] = 'Faire accepted the call but did not keep the description.';
                $ok = false;
            }
        }

        return [
            'success' => $ok,
            'message' => ($ok ? 'Description, item specifics and weight/size sent.' : 'Details sent with problems.')
                .($done > 0 ? ' Weight/size set on '.$done.' variation(s).' : '')
                .($notes !== [] ? ' '.implode(' | ', $notes) : '')
                .' ['.$report.']',
        ];
    }

    /**
     * Resend description, item specifics and weight / dimensions for SKUs that are already on Faire.
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message: string}
     */
    public function syncDetailsForSkus(array $skus): array
    {
        $skus = $this->uniqueSkus($skus);
        if ($skus === []) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        $products = ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', $skus)->get()->keyBy(fn ($r) => strtoupper(trim((string) $r->sku)));
        $byProduct = [];
        foreach ($skus as $sku) {
            $pm = $products->get(strtoupper(trim($sku)));
            if (! $pm) {
                continue;
            }
            $productId = $this->faireProductIdFromSkus([$sku]);
            if ($productId === '') {
                continue;
            }
            $byProduct[$productId][] = ['sku' => $sku, 'product' => $pm];
        }
        if ($byProduct === []) {
            return ['success' => false, 'message' => 'None of these SKUs has a Faire product yet.'];
        }
        $messages = [];
        $ok = true;
        foreach ($byProduct as $productId => $rows) {
            $r = $this->syncProductDetails((string) $productId, $rows, $rows[0]['product']);
            $ok = $ok && $r['success'];
            $messages[] = $productId.': '.$r['message'];
        }

        return ['success' => $ok, 'message' => implode("\n", $messages)];
    }

    /**
     * @param  list<array{sku: string, product: ProductMaster, price: float, images: list<string>, inv: int}>  $prepared
     * @return array{success: bool, message: string, goods_id?: string}
     */
    private function addVariantsToProduct(string $productId, array $prepared, string $title, ProductMaster $primary): array
    {
        $info = $this->api->getProductInfo($productId);
        $data = (! empty($info['success']) && is_array($info['data'] ?? null)) ? $info['data'] : [];
        $sets = $this->optionSetsFromProduct($data);
        if ($sets === []) {
            return $this->createProduct(
                $title,
                $primary,
                $prepared,
                $productId,
                $this->taxonomyFromProductData($data)
            );
        }

        $created = 0;
        foreach ($prepared as $row) {
            $payload = $this->variantPayload($row, $sets, $data);
            $res = $this->api->createVariant($productId, $payload);
            if (empty($res['success']) && $this->isMissingOptionsError((string) ($res['message'] ?? ''))) {
                $retry = $payload;
                unset($retry['options']);
                $retry['options'] = array_map(static function (array $opt) {
                    return array_filter([
                        'name' => $opt['name'] ?? null,
                        'value' => $opt['value'] ?? null,
                    ], fn ($v) => $v !== null && $v !== '');
                }, $payload['options']);
                $retryToken = (string) Str::uuid();
                $retry['idempotence_token'] = $retryToken;
                $retry['idempotency_token'] = $retryToken;
                $res = $this->api->createVariant($productId, $retry);
            }
            if (empty($res['success'])) {
                return [
                    'success' => false,
                    'message' => ($res['message'] ?? 'Faire add variant failed').' ('.$row['sku'].')',
                    'goods_id' => $productId,
                ];
            }
            $created++;
        }

        $sync = $this->syncProductDetails($productId, $prepared, $primary, false);

        return [
            'success' => true,
            'message' => 'Added '.$created.' variation(s) to the existing Faire listing. '.$sync['message'],
            'goods_id' => $productId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{name: string, id?: string}>
     */
    private function optionSetsFromProduct(array $data): array
    {
        $sets = [];
        foreach ([$data['variant_option_sets'] ?? [], $data['options'] ?? []] as $bag) {
            if (! is_array($bag)) {
                continue;
            }
            foreach ($bag as $key => $row) {
                if (is_string($row) && ! is_numeric($key)) {
                    $name = trim((string) $key);
                    if ($name !== '' && ! $this->hasOptionSet($sets, $name)) {
                        $sets[] = ['name' => $name];
                    }
                    continue;
                }
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? $row['option_name'] ?? $row['display_name'] ?? ''));
                if ($name === '' && ! is_numeric($key)) {
                    $name = trim((string) $key);
                }
                if ($name === '') {
                    continue;
                }
                $set = ['name' => $name];
                $id = trim((string) ($row['id'] ?? $row['option_id'] ?? $row['variant_option_set_id'] ?? ''));
                if ($id !== '') {
                    $set['id'] = $id;
                }
                if (! $this->hasOptionSet($sets, $name)) {
                    $sets[] = $set;
                }
            }
        }

        $variants = $data['variants'] ?? $data['product_variants'] ?? [];
        if (is_array($variants)) {
            foreach ($variants as $variant) {
                if (! is_array($variant)) {
                    continue;
                }
                foreach ($variant['options'] ?? [] as $opt) {
                    if (! is_array($opt)) {
                        continue;
                    }
                    $name = trim((string) ($opt['name'] ?? $opt['option_name'] ?? ''));
                    if ($name === '' || $this->hasOptionSet($sets, $name)) {
                        continue;
                    }
                    $set = ['name' => $name];
                    $id = trim((string) ($opt['id'] ?? $opt['option_id'] ?? ''));
                    if ($id !== '') {
                        $set['id'] = $id;
                    }
                    $sets[] = $set;
                }
            }
        }

        return $sets;
    }

    /**
     * @param  list<array{name: string, id?: string}>  $sets
     */
    private function hasOptionSet(array $sets, string $name): bool
    {
        foreach ($sets as $set) {
            if (strcasecmp((string) ($set['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function firstVariantOptionValues(array $data): array
    {
        $variants = $data['variants'] ?? $data['product_variants'] ?? [];
        if (! is_array($variants)) {
            return [];
        }
        foreach ($variants as $variant) {
            if (! is_array($variant) || ! is_array($variant['options'] ?? null)) {
                continue;
            }
            $out = [];
            foreach ($variant['options'] as $opt) {
                if (! is_array($opt)) {
                    continue;
                }
                $name = trim((string) ($opt['name'] ?? $opt['option_name'] ?? ''));
                $value = trim((string) ($opt['value'] ?? $opt['option_value'] ?? ''));
                if ($name !== '' && $value !== '') {
                    $out[$name] = $value;
                }
            }
            if ($out !== []) {
                return $out;
            }
        }

        return [];
    }

    /**
     * @param  list<array{name: string, id?: string}>  $sets
     * @return list<string>
     */
    private function existingOptionValuesForSet(array $data, string $name): array
    {
        $out = [];
        foreach ($data['variant_option_sets'] ?? [] as $row) {
            if (! is_array($row) || strcasecmp((string) ($row['name'] ?? ''), $name) !== 0) {
                continue;
            }
            foreach ($row['values'] ?? [] as $value) {
                $value = is_array($value) ? trim((string) ($value['value'] ?? $value['name'] ?? '')) : trim((string) $value);
                if ($value !== '') {
                    $out[] = $value;
                }
            }
        }
        foreach ($data['variants'] ?? $data['product_variants'] ?? [] as $variant) {
            if (! is_array($variant)) {
                continue;
            }
            foreach ($variant['options'] ?? [] as $opt) {
                if (! is_array($opt) || strcasecmp((string) ($opt['name'] ?? ''), $name) !== 0) {
                    continue;
                }
                $value = trim((string) ($opt['value'] ?? ''));
                if ($value !== '' && ! in_array($value, $out, true)) {
                    $out[] = $value;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array{sku: string, product: ProductMaster, price: float, images: list<string>, inv: int}  $row
     * @param  list<array{name: string, id?: string}>|string  $optionSets
     * @param  array<string, mixed>  $productData
     * @return array<string, mixed>
     */
    private function variantPayload(array $row, array|string $optionSets = 'Variation', array $productData = []): array
    {
        $wholesaleMinor = (int) round($row['price'] * 100);
        $retailMinor = (int) round($this->resolveRetailPrice($row['sku'], $row['product'], $row['price']) * 100);
        $sets = is_string($optionSets)
            ? [['name' => $optionSets]]
            : $optionSets;
        if ($sets === []) {
            $sets = [['name' => 'Variation']];
        }
        $copied = $this->firstVariantOptionValues($productData);
        $primaryName = (string) ($sets[0]['name'] ?? 'Variation');
        $used = $this->existingOptionValuesForSet($productData, $primaryName);
        $forced = trim((string) ($row['variation_value'] ?? ''));
        $primaryValue = $forced !== '' ? $forced : $this->optionValueForSku($row['sku'], $used);

        $options = [];
        foreach ($sets as $index => $set) {
            $name = trim((string) ($set['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $value = $index === 0
                ? $primaryValue
                : (string) ($copied[$name] ?? $primaryValue);
            $opt = ['name' => $name, 'value' => $value];
            if (trim((string) ($set['id'] ?? '')) !== '') {
                $opt['id'] = trim((string) $set['id']);
            }
            $options[] = $opt;
        }

        $token = (string) Str::uuid();

        $payload = [
            'sku' => $row['sku'],
            'idempotency_token' => $token,
            'idempotence_token' => $token,
            'options' => $options,
            'available_quantity' => max(0, (int) $row['inv']),
            'prices' => [[
                'geo_constraint' => ['country' => 'USA'],
                'wholesale_price' => ['amount_minor' => $wholesaleMinor, 'currency' => 'USD'],
                'retail_price' => ['amount_minor' => $retailMinor, 'currency' => 'USD'],
            ]],
        ];
        $variantImages = [];
        foreach (array_slice($row['images'] ?? [], 0, 8) as $url) {
            $url = trim((string) $url);
            if ($url !== '') {
                $variantImages[] = ['url' => $url];
            }
        }
        if ($variantImages !== []) {
            $payload['images'] = $variantImages;
        }
        $measure = $this->measurementsFor((string) $row['sku']);
        if ($measure !== null) {
            $payload['measurements'] = $measure;
            $payload['case_measurements'] = $measure;
        }

        return $payload;
    }

    /**
     * @param  list<string>  $used
     */
    private function optionValueForSku(string $sku, array $used = []): string
    {
        $sku = trim($sku);
        $stored = ListingManagerFamily::attributesForSku($sku)['name'];
        if ($stored !== '') {
            $candidate = $stored;
            $base = $candidate;
            $n = 2;
            while (in_array($candidate, $used, true)) {
                $candidate = $base.' '.$n;
                $n++;
            }

            return mb_substr($candidate, 0, 80);
        }
        $looksLikeSku = false;
        foreach ($used as $value) {
            if (stripos($value, 'KS ') !== false || preg_match('/\s/', $value)) {
                $looksLikeSku = true;
                break;
            }
        }
        if ($looksLikeSku || $used === []) {
            $candidate = $sku;
        } else {
            $parts = preg_split('/\s+/', $sku) ?: [];
            $tail = (string) end($parts);
            $map = [
                'GEAR' => 'Gear', 'PINK' => 'Pink', 'WH' => 'White', 'WHT' => 'White',
                'GLD' => 'Gold', 'GOLD' => 'Gold', 'BLK' => 'Black', 'RED' => 'Red',
                'BLU' => 'Blue', 'BLUE' => 'Blue',
            ];
            $candidate = $map[strtoupper($tail)] ?? (ucwords(strtolower($tail)) ?: $sku);
        }
        $base = $candidate;
        $n = 2;
        while (in_array($candidate, $used, true)) {
            $candidate = $base.' '.$n;
            $n++;
        }

        return $candidate;
    }

    private function isMissingOptionsError(string $message): bool
    {
        return str_contains(strtolower($message), 'must have options')
            || str_contains(strtolower($message), 'options');
    }

    /**
     * @param  list<array{sku: string, product: ProductMaster, price: float, images: list<string>, inv: int}>  $prepared
     */
    private function persistListed(array $prepared, string $productId, string $title): void
    {
        if ($productId === '') {
            return;
        }

        foreach ($prepared as $row) {
            $sku = $row['sku'];
            $metric = FaireMetric::query()->where('sku', $sku)->first() ?: new FaireMetric;
            $metric->sku = $sku;
            $metric->product_id = $productId;
            if ($title !== '' && Schema::hasColumn($metric->getTable(), 'product_name')) {
                $metric->product_name = $title;
            }
            if (($row['price'] ?? 0) > 0 && Schema::hasColumn($metric->getTable(), 'price')) {
                $metric->price = $row['price'];
            }
            if (Schema::hasColumn($metric->getTable(), 'inventory')) {
                $metric->inventory = (int) ($row['inv'] ?? 0);
            }
            $metric->save();

            $status = FaireListingStatus::where('sku', $sku)->first();
            $value = $status ? ($status->value ?? []) : [];
            $value['listed'] = 'Listed';
            $value['buyer_link'] = 'https://www.faire.com/product/'.$productId;
            $value['seller_link'] = 'https://www.faire.com/brand-portal/my-shop/products';
            FaireListingStatus::updateOrCreate(['sku' => $sku], ['value' => $value]);
        }
    }

    private function existingParentProductId(ProductMaster $primary): string
    {
        $parent = $this->groupKey($primary);
        $siblingSkus = ProductMaster::query()
            ->whereNull('deleted_at')
            ->where('parent', $parent)
            ->whereRaw('UPPER(TRIM(sku)) NOT LIKE ?', ['PARENT%'])
            ->pluck('sku')
            ->all();

        if ($siblingSkus === []) {
            $siblingSkus = [trim((string) $primary->sku)];
        }

        return $this->faireProductIdFromSkus($siblingSkus);
    }

    /**
     * @param  list<string>  $skus
     */
    private function faireProductIdFromSkus(array $skus): string
    {
        $metrics = FaireMetric::query()
            ->whereIn('sku', $skus)
            ->orderByDesc('id')
            ->get(['sku', 'product_id']);
        foreach ($metrics as $metric) {
            $id = $this->normalizeFaireProductId((string) ($metric->product_id ?? ''));
            if ($id !== '') {
                return $id;
            }
        }

        if (Schema::hasTable('faire_listing_statuses')) {
            $rows = FaireListingStatus::query()->whereIn('sku', $skus)->get(['sku', 'value']);
            foreach ($rows as $row) {
                $value = is_array($row->value) ? $row->value : [];
                foreach (['product_id', 'listing_id', 'buyer_link', 'seller_link'] as $key) {
                    $id = $this->normalizeFaireProductId((string) ($value[$key] ?? ''));
                    if ($id !== '') {
                        return $id;
                    }
                }
            }
        }

        return '';
    }

    private function normalizeFaireProductId(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/(p_[a-z0-9]+)/i', $raw, $match)) {
            return $match[1];
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string}|null
     */
    private function taxonomyFromProductData(array $data): ?array
    {
        foreach ([
            $data['taxonomy_type'] ?? null,
            $data['taxonomyType'] ?? null,
            $data['taxonomy_type_id'] ?? null,
            $data['taxonomyTypeId'] ?? null,
            $data['taxonomy'] ?? null,
            data_get($data, 'taxonomy.id'),
            data_get($data, 'taxonomy_type.id'),
            data_get($data, 'product.taxonomy_type'),
            data_get($data, 'product.taxonomy_type.id'),
        ] as $taxonomy) {
            if (is_string($taxonomy) && trim($taxonomy) !== '') {
                return ['id' => trim($taxonomy)];
            }
            if (is_array($taxonomy)) {
                $id = trim((string) ($taxonomy['id'] ?? $taxonomy['taxonomy_type_id'] ?? $taxonomy['taxonomyTypeId'] ?? ''));
                if ($id !== '') {
                    return ['id' => $id];
                }
            }
        }

        return null;
    }

    /**
     * @return array{id: string}|null
     */
    private function resolveTaxonomyType(string $fromProductId = ''): ?array
    {
        $configured = trim((string) config('services.faire.taxonomy_type_id', ''));
        if ($configured !== '') {
            return ['id' => $configured];
        }

        $ids = [];
        $fromProductId = $this->normalizeFaireProductId($fromProductId);
        if ($fromProductId !== '') {
            $ids[] = $fromProductId;
        }
        $any = FaireMetric::query()
            ->whereNotNull('product_id')
            ->where('product_id', '!=', '')
            ->orderByDesc('id')
            ->limit(8)
            ->pluck('product_id')
            ->all();
        foreach ($any as $id) {
            $id = $this->normalizeFaireProductId((string) $id);
            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if (Schema::hasTable('faire_listing_statuses')) {
            foreach (FaireListingStatus::query()->orderByDesc('id')->limit(20)->get(['value']) as $row) {
                $value = is_array($row->value) ? $row->value : [];
                foreach (['product_id', 'listing_id', 'buyer_link'] as $key) {
                    $id = $this->normalizeFaireProductId((string) ($value[$key] ?? ''));
                    if ($id !== '' && ! in_array($id, $ids, true)) {
                        $ids[] = $id;
                    }
                }
            }
        }

        foreach (array_slice($ids, 0, 8) as $existingId) {
            $info = $this->api->getProductInfo($existingId);
            $taxonomy = $this->taxonomyFromProductData(is_array($info['data'] ?? null) ? $info['data'] : []);
            if ($taxonomy !== null) {
                return $taxonomy;
            }
        }

        $list = $this->api->getProducts(['limit' => 10, 'page' => 1]);
        $products = $list['json']['products'] ?? $list['json']['items'] ?? [];
        if (is_array($products)) {
            foreach ($products as $product) {
                if (! is_array($product)) {
                    continue;
                }
                $taxonomy = $this->taxonomyFromProductData($product);
                if ($taxonomy !== null) {
                    return $taxonomy;
                }
                $listedId = $this->normalizeFaireProductId((string) ($product['id'] ?? ''));
                if ($listedId !== '' && ! in_array($listedId, $ids, true)) {
                    $info = $this->api->getProductInfo($listedId);
                    $taxonomy = $this->taxonomyFromProductData(is_array($info['data'] ?? null) ? $info['data'] : []);
                    if ($taxonomy !== null) {
                        return $taxonomy;
                    }
                }
            }
        }

        $res = $this->api->getTaxonomyTypes();
        $types = $res['types'] ?? [];
        if (isset($types[0]['id']) && trim((string) $types[0]['id']) !== '') {
            return ['id' => trim((string) $types[0]['id'])];
        }

        return null;
    }

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    private function normalizeOrganizationTags(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\s*,\s*/', $raw) ?: [];
        }
        $out = [];
        foreach ((array) $raw as $tag) {
            $tag = mb_substr(trim((string) $tag), 0, 20);
            if ($tag === '') {
                continue;
            }
            $key = strtolower($tag);
            if (isset($out[$key])) {
                continue;
            }
            $out[$key] = $tag;
            if (count($out) >= 250) {
                break;
            }
        }

        return array_values($out);
    }

    private function resolveTitle(ProductMaster $product, string $sku): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::titleFor($product);
        if ($fromVariation !== null) {
            return $fromVariation;
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return ListingManagerAmazonHydrator::titleFromProductMaster(
            $product->toArray(),
            'faire',
            [
                $shopify?->product_title,
                $shopify?->title,
                $product->parent,
                $sku,
            ]
        );
    }

    private function resolveWholesalePrice(string $sku, ProductMaster $product): ?float
    {
        return LmpStdPrice::forSku($sku);
    }

    private function resolveRetailPrice(string $sku, ProductMaster $product, float $wholesale): float
    {
        $values = is_array($product->Values) ? $product->Values : [];
        foreach (['msrp', 'MSRP', 'retail'] as $key) {
            if (isset($values[$key]) && is_numeric($values[$key]) && (float) $values[$key] > $wholesale) {
                return round((float) $values[$key], 2);
            }
        }

        return round($wholesale * 2, 2);
    }

    private function shopifyInv(string $sku): int
    {
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return (int) ($shopify->available_to_sell ?? $shopify->inv ?? 0);
    }

    /**
     * @return list<string>
     */
    private function productImages(ProductMaster $product, string $sku = ''): array
    {
        $sku = $sku !== '' ? $sku : trim((string) $product->sku);
        if (\App\Support\Marketplace\VariationListingContent::active()) {
            return ListingManagerAmazonHydrator::variationSkuImageUrls($sku, 8);
        }
        $color = ListingManagerAmazonHydrator::colorImageUrls($sku, trim((string) ($product->parent ?? '')), 8);
        if ($color !== []) {
            return $color;
        }

        $urls = [];
        $push = function (string $raw) use (&$urls): void {
            $raw = trim($raw);
            if ($raw === '' || in_array($raw, $urls, true)) {
                return;
            }
            $urls[] = $raw;
        };

        $push((string) ($product->main_image ?? ''));
        $push((string) ($product->main_image_brand ?? ''));
        for ($i = 1; $i <= 19; $i++) {
            $push((string) ($product->{'image'.$i} ?? ''));
        }
        $values = is_array($product->Values) ? $product->Values : [];
        foreach (['image_path', 'image', 'Image', 'main_image', 'photo'] as $key) {
            $raw = $values[$key] ?? '';
            $push(is_array($raw) ? (string) ($raw[0]['url'] ?? $raw[0] ?? '') : (string) $raw);
        }

        return $urls;
    }

    private function groupKey(ProductMaster $product): string
    {
        $parent = trim((string) ($product->parent ?? ''));

        return $parent !== '' ? $parent : trim((string) $product->sku);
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
            if ($sku !== '' && ! in_array($sku, $out, true)) {
                $out[] = $sku;
            }
        }

        return $out;
    }
}
